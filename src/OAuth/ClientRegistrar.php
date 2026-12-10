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

use Austral\McpBundle\Entity\Interfaces\McpOAuthClientInterface;
use Austral\McpBundle\EntityManager\McpOAuthClientEntityManager;
use Psr\Clock\ClockInterface;
use Random\RandomException;

/**
 * Austral Client Registrar.
 *
 * Dynamic Client Registration (RFC 7591): a public client only, for the authorization code with PKCE.
 *
 *   - redirect_uris: required, 1 to MAX_REDIRECT_URIS URIs allowed by the RedirectUriPolicy (else
 *     invalid_redirect_uri);
 *   - token_endpoint_auth_method: "none" only;
 *   - grant_types: authorization_code, and refresh_token; both by default (the server may change the metadata asked,
 *     RFC 7591, section 3.2.1: the response gives the values registered);
 *   - response_types: "code" only;
 *   - client_name: optional, MAX_NAME_LENGTH characters at most, the control characters removed; shown to the user
 *     as given by the client (not verified);
 *   - scope: optional, known scopes only; the other metadata are ignored.
 *
 * The client gets an identifier (OAuthTokenGenerator::clientId()) and no secret.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ClientRegistrar
{
  /**
   * Redirect URIs of a client, at most.
   */
  public const int MAX_REDIRECT_URIS = 10;

  /**
   * Characters of the name of a client, at most (length of the column).
   */
  public const int MAX_NAME_LENGTH = 100;

  /**
   * ClientRegistrar constructor
   *
   * @param McpOAuthClientEntityManager $clients
   * @param RedirectUriPolicy           $redirectUris
   * @param OAuthTokenGenerator         $generator
   * @param ClockInterface|null         $clock
   */
  public function __construct(
    private readonly McpOAuthClientEntityManager $clients,
    private readonly RedirectUriPolicy $redirectUris,
    private readonly OAuthTokenGenerator $generator,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * register
   * Checks the metadata of a client and saves it.
   *
   * @param array<array-key, mixed> $metadata The JSON object sent by the client
   *
   * @return McpOAuthClientInterface
   *
   * @throws OAuthException  invalid_redirect_uri or invalid_client_metadata
   * @throws \LogicException when the entity of the clients does not implement McpOAuthClientInterface
   * @throws RandomException when no source of randomness is available
   */
  public function register(array $metadata): McpOAuthClientInterface
  {
    $redirectUris = $metadata['redirect_uris'] ?? null;
    if (!\is_array($redirectUris) || [] === $redirectUris || \count($redirectUris) > self::MAX_REDIRECT_URIS || !array_is_list($redirectUris))
    {
      throw new OAuthException(OAuthException::INVALID_REDIRECT_URI, \sprintf('redirect_uris must be a list of 1 to %d URIs.', self::MAX_REDIRECT_URIS));
    }
    foreach ($redirectUris as $uri)
    {
      if (!\is_string($uri) || !$this->redirectUris->isAllowed($uri))
      {
        throw new OAuthException(OAuthException::INVALID_REDIRECT_URI, 'A redirect URI is not allowed by this server: HTTPS (or HTTP on a loopback host), no fragment, and a host allowed by the site.');
      }
    }
    /** @var list<string> $redirectUris */
    $redirectUris = array_values(array_unique($redirectUris));

    $method = $metadata['token_endpoint_auth_method'] ?? 'none';
    if ('none' !== $method)
    {
      throw new OAuthException(OAuthException::INVALID_CLIENT_METADATA, 'token_endpoint_auth_method must be "none": only public clients (PKCE) are registered.');
    }
    $grantTypes = $this->grantTypes($metadata['grant_types'] ?? null);
    $responseTypes = $metadata['response_types'] ?? ['code'];
    if (['code'] !== $responseTypes)
    {
      throw new OAuthException(OAuthException::INVALID_CLIENT_METADATA, 'response_types must be ["code"].');
    }
    $scope = $metadata['scope'] ?? '';
    if (!\is_string($scope) || [] !== array_diff(Scope::parse($scope), Scope::SUPPORTED))
    {
      throw new OAuthException(OAuthException::INVALID_CLIENT_METADATA, \sprintf('scope must contain only %s.', Scope::format(Scope::SUPPORTED)));
    }

    $client = $this->clients->create();
    if (!$client instanceof McpOAuthClientInterface)
    {
      throw new \LogicException(\sprintf('The OAuth client entity must implement %s.', McpOAuthClientInterface::class));
    }
    $client->setClientId($this->generator->clientId())
      ->setClientName(self::name($metadata['client_name'] ?? null))
      ->setRedirectUris($redirectUris)
      ->setGrantTypes($grantTypes)
      ->setSource(McpOAuthClientInterface::SOURCE_DCR)
      ->setCreatedAt($this->clock?->now() ?? new \DateTimeImmutable());
    $this->clients->update($client);

    return $client;
  }

  /**
   * response
   * The client information response (RFC 7591, section 3.2.1): the metadata registered, no secret.
   *
   * @param McpOAuthClientInterface $client
   *
   * @return array<string, mixed>
   */
  public static function response(McpOAuthClientInterface $client): array
  {
    return array_filter([
      'client_id' => $client->getClientId(),
      'client_id_issued_at' => $client->getCreatedAt()->getTimestamp(),
      'client_name' => $client->getClientName(),
      'redirect_uris' => $client->getRedirectUris(),
      'grant_types' => $client->getGrantTypes(),
      'response_types' => ['code'],
      'token_endpoint_auth_method' => 'none',
    ], static fn (mixed $value): bool => null !== $value);
  }

  /**
   * grantTypes
   *
   * @param mixed $grantTypes
   *
   * @return list<string>
   *
   * @throws OAuthException invalid_client_metadata
   */
  private function grantTypes(mixed $grantTypes): array
  {
    $supported = [TokenService::GRANT_AUTHORIZATION_CODE, TokenService::GRANT_REFRESH_TOKEN];
    if (null === $grantTypes)
    {
      return $supported;
    }
    if (!\is_array($grantTypes) || !\in_array(TokenService::GRANT_AUTHORIZATION_CODE, $grantTypes, true) || [] !== array_diff($grantTypes, $supported))
    {
      throw new OAuthException(OAuthException::INVALID_CLIENT_METADATA, 'grant_types must contain authorization_code, and refresh_token only.');
    }

    return array_values(array_filter($supported, static fn (string $type): bool => \in_array($type, $grantTypes, true)));
  }

  /**
   * name
   *
   * @param mixed $name
   *
   * @return string|null
   *
   * @throws OAuthException invalid_client_metadata
   */
  private static function name(mixed $name): ?string
  {
    if (null === $name)
    {
      return null;
    }
    if (!\is_string($name))
    {
      throw new OAuthException(OAuthException::INVALID_CLIENT_METADATA, 'client_name must be a string.');
    }
    $name = trim((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $name));
    if (mb_strlen($name) > self::MAX_NAME_LENGTH)
    {
      throw new OAuthException(OAuthException::INVALID_CLIENT_METADATA, \sprintf('client_name must contain %d characters at most.', self::MAX_NAME_LENGTH));
    }

    return '' === $name ? null : $name;
  }
}
