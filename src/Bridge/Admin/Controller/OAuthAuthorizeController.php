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
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\AdminBundle\View\AdminView;
use Austral\McpBundle\OAuth\AuthorizationRequest;
use Austral\McpBundle\OAuth\AuthorizationService;
use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\OAuth\OAuthException;
use Austral\McpBundle\OAuth\RedirectUriPolicy;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\OAuth\TokenService;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Random\RandomException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\AuthenticationTrustResolverInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * Austral OAuth Authorize Controller.
 *
 * The authorization endpoint of the authorization server of the MCP server, under the path of the admin (route
 * austral_mcp_oauth_authorize): behind the firewall of the admin, so the login of the admin (its throttling, its
 * login link) and ROLE_ADMIN_ACCESS (access_control of the admin); a user not logged in is sent to the login page
 * and back here after it (target path of the firewall). A user remembered (remember me) logs in again: the consent
 * needs a full authentication.
 *
 *   - GET: the request is checked (AuthorizationService), then the page of the consent shows the name of the client
 *     (given by the client itself), the host of its redirect URI (a warning for a loopback host: any program of the
 *     computer may listen on it), the user and the scopes asked for: the reading always, the writing on a checkbox
 *     (unchecked, only the reading is granted);
 *   - POST (the form of the consent, CSRF token of the admin): the request is checked again; "allow" saves the
 *     authorization and sends its code to the client, "deny" sends access_denied; with "state" and "iss" (RFC 9207),
 *     by a redirection 303.
 *
 * An error of the client or of its redirect URI is shown to the user (400), never sent to an URI that is not trusted;
 * the other errors go to the client. The pages are not kept (no-store), not framed (clickjacking) and send no
 * referrer. Not found (404) when OAuth is not available.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthAuthorizeController extends AbstractAdminController
{
  /**
   * Template of the page of the consent (and of its errors).
   */
  public const string TEMPLATE = '@AustralMcp/admin/oauth-authorize.html.twig';

  /**
   * Value of the field "decision" that grants the authorization.
   */
  public const string DECISION_ALLOW = 'allow';

  /**
   * Name of the checkbox of the scope mcp:write.
   */
  public const string FIELD_WRITE = 'grant_write';

  /**
   * OAuthAuthorizeController constructor
   *
   * @param RouterInterface                      $router
   * @param Environment                          $twig
   * @param TokenStorageInterface                $tokenStorage
   * @param AuthenticationTrustResolverInterface $trustResolver
   * @param CsrfGuard                            $csrf
   * @param OAuthEndpoints                       $endpoints
   * @param AuthorizationService                 $authorizations
   * @param TokenService                         $tokens
   */
  public function __construct(
    RouterInterface $router,
    Environment $twig,
    private readonly TokenStorageInterface $tokenStorage,
    private readonly AuthenticationTrustResolverInterface $trustResolver,
    private readonly CsrfGuard $csrf,
    private readonly OAuthEndpoints $endpoints,
    private readonly AuthorizationService $authorizations,
    private readonly TokenService $tokens,
  ) {
    parent::__construct($router, $twig);
  }

  /**
   * authorize
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException     when OAuth is not available
   * @throws AccessDeniedException     when the user is not fully authenticated (he logs in again)
   * @throws AccessDeniedHttpException without an Austral user, or without a valid CSRF token (POST)
   * @throws RandomException           when no source of randomness is available
   */
  public function authorize(Request $request): Response
  {
    if (!$this->endpoints->isAvailable($request))
    {
      throw new NotFoundHttpException('OAuth is not available.');
    }
    $token = $this->tokenStorage->getToken();
    if (!$this->trustResolver->isFullFledged($token))
    {
      throw new AccessDeniedException('The consent needs a full authentication.');
    }
    $user = $token?->getUser();
    if (!$user instanceof UserInterface)
    {
      throw new AccessDeniedHttpException('The authorization needs an Austral user.');
    }

    $post = $request->isMethod('POST');
    try
    {
      $authorizationRequest = $this->authorizations->validate($post ? $request->request->all() : $request->query->all());
      if (!$post)
      {
        return $this->consent($authorizationRequest, $user);
      }
      $this->csrf->check($request);
      if (self::DECISION_ALLOW !== $request->request->getString('decision'))
      {
        throw new OAuthException(OAuthException::ACCESS_DENIED, 'The user denied the authorization.', redirectUri: $authorizationRequest->redirectUri, state: $authorizationRequest->state);
      }
      $scopes = [Scope::READ];
      if (\in_array(Scope::WRITE, $authorizationRequest->scopes, true) && $request->request->getBoolean(self::FIELD_WRITE))
      {
        $scopes[] = Scope::WRITE;
      }
      $code = $this->tokens->approve($authorizationRequest, $user, $scopes);

      return $this->secure(new RedirectResponse($this->authorizations->successUrl($authorizationRequest, $code, $request), Response::HTTP_SEE_OTHER));
    }
    catch (OAuthException $exception)
    {
      if (null !== $exception->getRedirectUri())
      {
        return $this->secure(new RedirectResponse($this->authorizations->errorUrl($exception, $request), Response::HTTP_SEE_OTHER));
      }

      return $this->secure($this->renderPage(new AdminView('mcp-oauth-authorize', self::TEMPLATE, [
        'heading' => 'mcp.oauth.authorize.title',
        'error' => OAuthException::INVALID_CLIENT === $exception->getError() ? 'mcp.oauth.authorize.errors.invalid_client' : 'mcp.oauth.authorize.errors.invalid_redirect_uri',
      ], Response::HTTP_BAD_REQUEST, 'mcp.oauth.authorize.title', true)));
    }
  }

  /**
   * consent
   * The page of the consent.
   *
   * @param AuthorizationRequest $authorizationRequest
   * @param UserInterface        $user
   *
   * @return Response
   */
  private function consent(AuthorizationRequest $authorizationRequest, UserInterface $user): Response
  {
    $client = $authorizationRequest->client;

    return $this->secure($this->renderPage(new AdminView('mcp-oauth-authorize', self::TEMPLATE, [
      'heading' => 'mcp.oauth.authorize.title',
      'error' => null,
      'client_name' => $client->getClientName(),
      'redirect_host' => RedirectUriPolicy::host($authorizationRequest->redirectUri),
      'loopback' => RedirectUriPolicy::isLoopback($authorizationRequest->redirectUri),
      // The name of the user (User::__toString(): his name, else his email), never his identifier (his id)
      'user' => (string) $user,
      'write' => \in_array(Scope::WRITE, $authorizationRequest->scopes, true),
      'parameters' => $authorizationRequest->parameters(),
      'field_write' => self::FIELD_WRITE,
      'decision_allow' => self::DECISION_ALLOW,
    ], Response::HTTP_OK, 'mcp.oauth.authorize.title', true)));
  }

  /**
   * secure
   * Not kept, not framed, no referrer (the URL has the state, the redirection has the code).
   *
   * @param Response $response
   *
   * @return Response
   */
  private function secure(Response $response): Response
  {
    $response->headers->set('Cache-Control', 'no-store, private');
    $response->headers->set('Pragma', 'no-cache');
    $response->headers->set('X-Frame-Options', 'DENY');
    $response->headers->set('Referrer-Policy', 'no-referrer');

    return $response;
  }
}
