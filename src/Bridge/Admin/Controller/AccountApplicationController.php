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
use Austral\McpBundle\Entity\Interfaces\McpOAuthAuthorizationInterface;
use Austral\McpBundle\EntityManager\McpOAuthAuthorizationEntityManager;
use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\OAuth\TokenService;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Environment;

/**
 * Austral Account Application Controller.
 *
 * The "connected applications" of the user of the session in "my account" (the block of AccountPageListener):
 * revoke revokes one of his OAuth authorizations and its tokens (POST, CSRF token of the admin); the authorization
 * of another user is not found (404), whatever the roles of the user of the session. Not found either when OAuth is
 * disabled.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccountApplicationController extends AbstractAdminController
{
  public const string ROUTE_REVOKE = 'austral_mcp_admin_application_revoke';

  /**
   * AccountApplicationController constructor
   *
   * @param RouterInterface                    $router
   * @param Environment                        $twig
   * @param TokenStorageInterface              $tokenStorage
   * @param CsrfGuard                          $csrf
   * @param OAuthEndpoints                     $endpoints
   * @param McpOAuthAuthorizationEntityManager $authorizations
   * @param TokenService                       $tokens
   */
  public function __construct(
    RouterInterface $router,
    Environment $twig,
    private readonly TokenStorageInterface $tokenStorage,
    private readonly CsrfGuard $csrf,
    private readonly OAuthEndpoints $endpoints,
    private readonly McpOAuthAuthorizationEntityManager $authorizations,
    private readonly TokenService $tokens,
  ) {
    parent::__construct($router, $twig);
  }

  /**
   * revoke
   *
   * @param Request $request
   * @param string  $id
   *
   * @return Response
   *
   * @throws NotFoundHttpException     when OAuth is disabled, or the user has no authorization with this id
   * @throws AccessDeniedHttpException without an Austral user or a valid CSRF token
   */
  public function revoke(Request $request, string $id): Response
  {
    if (!$this->endpoints->isEnabled())
    {
      throw new NotFoundHttpException('OAuth is disabled.');
    }
    $user = $this->tokenStorage->getToken()?->getUser();
    if (!$user instanceof UserInterface)
    {
      throw new AccessDeniedHttpException('The connected applications need an Austral user.');
    }
    $this->csrf->check($request);

    $authorization = $this->authorizations->retrieveById($id);
    // The authorization of another user is not found, as an unknown one
    if (!$authorization instanceof McpOAuthAuthorizationInterface || (string) $authorization->getUser()->getId() !== (string) $user->getId())
    {
      throw new NotFoundHttpException('No authorization with this id.');
    }
    $this->tokens->revokeAuthorization($authorization);
    FormPage::flash($request, 'success', 'mcp.oauth.applications.flash.revoked');

    return new RedirectResponse($this->router->generate(AdminRouteLoader::ROUTE_ACCOUNT), Response::HTTP_SEE_OTHER);
  }
}
