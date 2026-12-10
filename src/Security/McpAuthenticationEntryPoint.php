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

namespace Austral\McpBundle\Security;

use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\JsonRpc\Error;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Austral Mcp Authentication Entry Point.
 *
 * The responses of the MCP server to a client that is not allowed, a JSON-RPC error in a JSON body:
 *
 *   - 401 without token (entry_point of the firewall, and the McpController in defense in depth) and with a token
 *     refused (failure_handler of the authenticator access_token, error="invalid_token"): the header
 *     WWW-Authenticate gives the URL of the protected resource metadata and the scopes when OAuth is available, so
 *     that the client starts the authorization (MCP: a 401 with resource_metadata starts the sign-in);
 *   - 403 for a tool that needs a scope the token has not (error="insufficient_scope", scope: the scopes needed),
 *     so that the client asks the user for more (step-up authorization).
 *
 * The reason of a refusal is never given (a token unknown, expired or revoked gets the same answer).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpAuthenticationEntryPoint implements AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface
{
  /**
   * McpAuthenticationEntryPoint constructor
   *
   * @param OAuthEndpoints $endpoints
   * @param McpTranslator  $translator
   */
  public function __construct(
    private readonly OAuthEndpoints $endpoints,
    private readonly McpTranslator $translator,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function start(Request $request, ?AuthenticationException $authException = null): Response
  {
    return $this->unauthorized($request);
  }

  /**
   * {@inheritDoc}
   */
  public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
  {
    return $this->unauthorized($request, 'invalid_token');
  }

  /**
   * unauthorized
   * The response 401.
   *
   * @param Request     $request
   * @param string|null $error   invalid_token when a token was refused
   *
   * @return Response
   */
  public function unauthorized(Request $request, ?string $error = null): Response
  {
    $message = $this->translator->trans($this->endpoints->isAvailable($request) ? 'mcp.errors.unauthenticated_oauth' : 'mcp.errors.unauthenticated');

    return new JsonResponse(Error::forInvalidRequest($message), Response::HTTP_UNAUTHORIZED, [
      'WWW-Authenticate' => $this->endpoints->challenge($request, $error),
    ]);
  }

  /**
   * insufficientScope
   * The response 403 of a tool that needs a scope the token has not.
   *
   * @param Request         $request
   * @param string          $scope   The scope needed
   * @param string|int|null $id      Id of the JSON-RPC request
   *
   * @return Response
   */
  public function insufficientScope(Request $request, string $scope, string|int|null $id): Response
  {
    return new JsonResponse(Error::forInvalidRequest($this->translator->trans('mcp.errors.insufficient_scope', ['%scope%' => $scope]), $id), Response::HTTP_FORBIDDEN, [
      'WWW-Authenticate' => $this->endpoints->challenge($request, 'insufficient_scope', 'The token of the application does not allow this tool.', [$scope]),
    ]);
  }
}
