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

namespace Austral\McpBundle\OAuth;

use Austral\McpBundle\EntityManager\McpOAuthClientEntityManager;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Authorization Service.
 *
 * The authorization endpoint (OAuth 2.1, section 4.1.1): checks an authorization request and builds the URL that
 * sends its answer to the client.
 *
 * The client (client_id) and its redirect URI are checked first: when one of them is not valid, the error is shown
 * to the user, never sent to an URI that is not trusted (no redirection). The redirect URI must be one of the URIs
 * registered by the client (exactly, the port aside for a loopback host), and still allowed by the site; it may be
 * omitted only when the client has registered one URI. Then the errors are sent to the redirect URI, with "state"
 * and "iss":
 *
 *   - response_type: "code" only (unsupported_response_type);
 *   - PKCE: code_challenge (43 characters, base64url of a SHA-256) with code_challenge_method "S256"; "plain" and a
 *     request without method are refused (invalid_request);
 *   - scope: the scopes of the MCP server (both by default; mcp:write includes mcp:read), offline_access accepted;
 *     an unknown scope is refused (invalid_scope);
 *   - resource (RFC 8707): the URL of the MCP server, this one by default (invalid_target).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AuthorizationService
{
  /**
   * Characters of the state, at most.
   */
  public const int STATE_MAX_LENGTH = 1000;

  /**
   * AuthorizationService constructor
   *
   * @param McpOAuthClientEntityManager $clients
   * @param RedirectUriPolicy           $redirectUris
   * @param OAuthEndpoints              $endpoints
   */
  public function __construct(
    private readonly McpOAuthClientEntityManager $clients,
    private readonly RedirectUriPolicy $redirectUris,
    private readonly OAuthEndpoints $endpoints,
  ) {
  }

  /**
   * validate
   *
   * @param array<array-key, mixed> $parameters Parameters of the request (query of a GET, body of the POST of the consent)
   *
   * @return AuthorizationRequest
   *
   * @throws OAuthException with a redirect URI when the error is sent to the client, without one when it is shown
   */
  public function validate(array $parameters): AuthorizationRequest
  {
    $clientId = self::string($parameters, 'client_id');
    $client = null !== $clientId ? $this->clients->getRepository()?->retrieveByClientId($clientId) : null;
    if (null === $client)
    {
      throw new OAuthException(OAuthException::INVALID_CLIENT, 'The client is unknown.');
    }
    $redirectUri = self::string($parameters, 'redirect_uri');
    if (null === $redirectUri)
    {
      $registered = $client->getRedirectUris();
      $redirectUri = 1 === \count($registered) ? $registered[0] : null;
    }
    if (null === $redirectUri || !$this->redirectUris->isAllowed($redirectUri) || [] === array_filter($client->getRedirectUris(), static fn (string $registered): bool => RedirectUriPolicy::matches($registered, $redirectUri)))
    {
      throw new OAuthException(OAuthException::INVALID_REQUEST, 'The redirect URI is not a redirect URI of the client.');
    }

    // From here, the errors are sent to the client
    $state = self::string($parameters, 'state');
    if (null !== $state && \strlen($state) > self::STATE_MAX_LENGTH)
    {
      throw new OAuthException(OAuthException::INVALID_REQUEST, 'The state is too long.', redirectUri: $redirectUri);
    }
    if ('code' !== self::string($parameters, 'response_type'))
    {
      throw new OAuthException(OAuthException::UNSUPPORTED_RESPONSE_TYPE, 'Only the response type "code" is supported.', redirectUri: $redirectUri, state: $state);
    }
    $challenge = self::string($parameters, 'code_challenge');
    if (AuthorizationRequest::CODE_CHALLENGE_METHOD !== self::string($parameters, 'code_challenge_method') || null === $challenge || 1 !== preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge))
    {
      throw new OAuthException(OAuthException::INVALID_REQUEST, 'PKCE is required, with the method S256.', redirectUri: $redirectUri, state: $state);
    }
    $requested = Scope::parse(self::string($parameters, 'scope') ?? Scope::format(Scope::RESOURCE));
    if ([] !== array_diff($requested, Scope::SUPPORTED) || [] === Scope::resourceScopes($requested))
    {
      throw new OAuthException(OAuthException::INVALID_SCOPE, \sprintf('The scopes must be among: %s.', Scope::format(Scope::SUPPORTED)), redirectUri: $redirectUri, state: $state);
    }
    // mcp:write includes mcp:read: the user may grant the reading only
    $scopes = \in_array(Scope::WRITE, $requested, true) ? Scope::RESOURCE : [Scope::READ];
    $expected = $this->endpoints->resource();
    $resource = $parameters['resource'] ?? $expected;
    if (!\is_string($resource) || !OAuthEndpoints::isSameResource($resource, $expected))
    {
      throw new OAuthException(OAuthException::INVALID_TARGET, 'The resource is not the MCP server of this authorization server.', redirectUri: $redirectUri, state: $state);
    }

    return new AuthorizationRequest($client, $redirectUri, $challenge, $scopes, $expected, $state);
  }

  /**
   * successUrl
   * The redirect URI with the code, the state and the issuer.
   *
   * @param AuthorizationRequest $authorizationRequest
   * @param string               $code
   * @param Request              $request
   *
   * @return string
   */
  public function successUrl(AuthorizationRequest $authorizationRequest, #[\SensitiveParameter] string $code, Request $request): string
  {
    return self::append($authorizationRequest->redirectUri, [
      'code' => $code,
      'state' => $authorizationRequest->state,
      'iss' => $this->endpoints->issuer($request),
    ]);
  }

  /**
   * errorUrl
   * The redirect URI of an error sent to the client, with the state and the issuer.
   *
   * @param OAuthException $exception With its redirect URI
   * @param Request        $request
   *
   * @return string
   *
   * @throws \LogicException when the error is not sent to the client
   */
  public function errorUrl(OAuthException $exception, Request $request): string
  {
    $redirectUri = $exception->getRedirectUri() ?? throw new \LogicException('This OAuth error is not sent to the client.');

    return self::append($redirectUri, [
      'error' => $exception->getError(),
      'error_description' => $exception->getDescription(),
      'state' => $exception->getState(),
      'iss' => $this->endpoints->issuer($request),
    ]);
  }

  /**
   * append
   * Adds parameters to the query of an URI (after its own parameters).
   *
   * @param string                     $uri
   * @param array<string, string|null> $parameters The null values are not added
   *
   * @return string
   */
  private static function append(string $uri, array $parameters): string
  {
    $query = http_build_query(array_filter($parameters, static fn (?string $value): bool => null !== $value), '', '&', \PHP_QUERY_RFC3986);

    return $uri.(str_contains($uri, '?') ? '&' : '?').$query;
  }

  /**
   * string
   *
   * @param array<array-key, mixed> $parameters
   * @param string                  $name
   *
   * @return string|null Null when the parameter is missing, empty or not a string
   */
  private static function string(array $parameters, string $name): ?string
  {
    $value = $parameters[$name] ?? null;

    return \is_string($value) && '' !== $value ? $value : null;
  }
}
