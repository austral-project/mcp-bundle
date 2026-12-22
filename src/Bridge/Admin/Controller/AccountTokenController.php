<?php

/*
 * This file is part of the Austral Mcp Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\McpBundle\Bridge\Admin\Controller;

use Austral\AdminBundle\Controller\AbstractAdminController;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\AdminBundle\View\AdminView;
use Austral\McpBundle\Entity\Interfaces\McpAccessTokenInterface;
use Austral\McpBundle\EntityManager\McpAccessTokenEntityManager;
use Austral\McpBundle\Security\AccessTokenIssuer;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Random\RandomException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Environment;

/**
 * Austral Account Token Controller.
 *
 * The personal access tokens of the user of the session, from "my account" of the admin (the block of
 * AccountPageListener). Routes of config/routes.yaml, behind the firewall of the admin, with the AdminHttpEvent
 * (the page has the layout of the admin). POST and the CSRF token of the admin only.
 *
 *   - create: creates a token of the user (name, days, at most AccessTokenIssuer::MAX_DAYS) and answers the POST
 *     with the page that shows it once, with the URL of the MCP server and the command of Claude Code. The token is
 *     never stored, nor put in the session or in a flash message: the page is the response of the POST itself (not a
 *     redirection), and it is not kept by the browser nor by a proxy (Cache-Control: no-store). A wrong name or
 *     number of days goes back to "my account" with an error.
 *   - revoke: revokes a token of the user; the token of another user is not found (404), whatever the roles of the
 *     user of the session.
 *   - delete: deletes a revoked token of the user, no longer in the lists; a token not revoked is not found.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccountTokenController extends AbstractAdminController
{
  public const string ROUTE_CREATE = 'austral_mcp_admin_token_create';

  public const string ROUTE_REVOKE = 'austral_mcp_admin_token_revoke';

  public const string ROUTE_DELETE = 'austral_mcp_admin_token_delete';

  /**
   * Route of the MCP server (config/routes.yaml).
   */
  public const string ROUTE_SERVER = 'austral_mcp';

  /**
   * Template of the page of a token just created.
   */
  public const string TEMPLATE_CREATED = '@AustralMcp/admin/token-created.html.twig';

  /**
   * Name of the MCP server in the command of Claude Code, when the host gives none.
   */
  public const string DEFAULT_SERVER_NAME = 'austral';

  /**
   * AccountTokenController constructor
   *
   * @param RouterInterface             $router
   * @param Environment                 $twig
   * @param TokenStorageInterface       $tokenStorage
   * @param CsrfGuard                   $csrf
   * @param AccessTokenIssuer           $issuer
   * @param McpAccessTokenEntityManager $tokens
   */
  public function __construct(
    RouterInterface $router,
    Environment $twig,
    private readonly TokenStorageInterface $tokenStorage,
    private readonly CsrfGuard $csrf,
    private readonly AccessTokenIssuer $issuer,
    private readonly McpAccessTokenEntityManager $tokens,
  ) {
    parent::__construct($router, $twig);
  }

  /**
   * create
   * Creates a token of the user of the session and shows it once.
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws AccessDeniedHttpException without an Austral user or a valid CSRF token
   * @throws RandomException           when no source of randomness is available
   */
  public function create(Request $request): Response
  {
    $user = $this->user();
    $this->csrf->check($request);

    $name = trim($request->request->getString('name'));
    $days = $request->request->getString('days');
    if (!AccessTokenIssuer::isValidName($name))
    {
      return $this->backToAccount($request, 'error', 'mcp.tokens.flash.invalid_name');
    }
    if (1 !== preg_match('/^[1-9]\d{0,5}$/D', $days) || !AccessTokenIssuer::isValidDays((int) $days))
    {
      return $this->backToAccount($request, 'error', 'mcp.tokens.flash.invalid_days');
    }

    $issued = $this->issuer->issue($user, $name, (int) $days);
    $serverUrl = $this->router->generate(self::ROUTE_SERVER, [], UrlGeneratorInterface::ABSOLUTE_URL);
    // Named after the host of the MCP server (its own host with austral_mcp.host, not the host of the admin)
    $serverHost = parse_url($serverUrl, \PHP_URL_HOST);
    $serverName = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(\is_string($serverHost) ? $serverHost : $request->getHost())), '-') ?: self::DEFAULT_SERVER_NAME;

    $response = $this->renderPage(new AdminView('mcp-token-created', self::TEMPLATE_CREATED, [
      'heading' => 'mcp.tokens.created.title',
      'token' => $issued->token,
      'name' => $issued->entity->getName(),
      'expires_at' => $issued->entity->getExpiresAt(),
      'server_url' => $serverUrl,
      'command' => \sprintf('claude mcp add --transport http %s %s --header "Authorization: Bearer %s"', $serverName, $serverUrl, $issued->token),
      'account_url' => $this->router->generate(AdminRouteLoader::ROUTE_ACCOUNT),
    ], Response::HTTP_OK, 'mcp.tokens.created.title', true));
    // The token is in this response only: neither the browser nor a proxy keeps it.
    $response->headers->set('Cache-Control', 'no-store, private');
    $response->headers->set('Pragma', 'no-cache');

    return $response;
  }

  /**
   * revoke
   * Revokes a token of the user of the session.
   *
   * @param Request $request
   * @param string  $id
   *
   * @return Response
   *
   * @throws AccessDeniedHttpException without an Austral user or a valid CSRF token
   * @throws NotFoundHttpException     when the user of the session has no token with this id
   */
  public function revoke(Request $request, string $id): Response
  {
    $user = $this->user();
    $this->csrf->check($request);
    $this->issuer->revoke($this->token($user, $id) ?? throw new NotFoundHttpException('No access token with this id.'));

    return $this->backToAccount($request, 'success', 'mcp.tokens.flash.revoked');
  }

  /**
   * delete
   * Deletes a revoked token of the user of the session.
   *
   * @param Request $request
   * @param string  $id
   *
   * @return Response
   *
   * @throws AccessDeniedHttpException without an Austral user or a valid CSRF token
   * @throws NotFoundHttpException     when the user of the session has no revoked token with this id
   */
  public function delete(Request $request, string $id): Response
  {
    $user = $this->user();
    $this->csrf->check($request);
    $token = $this->token($user, $id);
    if (null === $token?->getRevokedAt())
    {
      throw new NotFoundHttpException('No revoked access token with this id.');
    }
    $this->tokens->delete($token);

    return $this->backToAccount($request, 'success', 'mcp.tokens.flash.deleted');
  }

  /**
   * token
   *
   * @param UserInterface $user
   * @param string        $id
   *
   * @return McpAccessTokenInterface|null Null for the token of another user, as for an unknown token
   */
  private function token(UserInterface $user, string $id): ?McpAccessTokenInterface
  {
    $token = $this->tokens->retrieveById($id);

    return $token instanceof McpAccessTokenInterface && (string) $token->getUser()->getId() === (string) $user->getId() ? $token : null;
  }

  /**
   * user
   * The user of the session.
   *
   * @return UserInterface
   *
   * @throws AccessDeniedHttpException without an Austral user
   */
  private function user(): UserInterface
  {
    $user = $this->tokenStorage->getToken()?->getUser();
    if (!$user instanceof UserInterface)
    {
      throw new AccessDeniedHttpException('The MCP tokens need an Austral user.');
    }

    return $user;
  }

  /**
   * backToAccount
   * Back to "my account" with a message (a translation key, never a token).
   *
   * @param Request $request
   * @param string  $type    success or error
   * @param string  $message Translation key (domain austral)
   *
   * @return RedirectResponse
   */
  private function backToAccount(Request $request, string $type, string $message): RedirectResponse
  {
    FormPage::flash($request, $type, $message);

    return new RedirectResponse($this->router->generate(AdminRouteLoader::ROUTE_ACCOUNT), Response::HTTP_SEE_OTHER);
  }
}
