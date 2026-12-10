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

use Austral\McpBundle\Entity\Interfaces\McpOAuthAuthorizationInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthClientInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthCodeInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthTokenInterface;
use Austral\McpBundle\EntityManager\McpOAuthAuthorizationEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthClientEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthCodeEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthTokenEntityManager;
use Austral\McpBundle\Repository\McpOAuthCodeRepository;
use Austral\McpBundle\Repository\McpOAuthTokenRepository;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Psr\Clock\ClockInterface;
use Random\RandomException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Austral Token Service.
 *
 * The codes and the tokens of the authorization server:
 *
 *   - approve(): the consent of the user: an authorization (the family of the codes and tokens) and its code, used
 *     once within the lifetime of the codes;
 *   - token(): the token endpoint (OAuth 2.1, section 3.2), public clients (client_id, no secret):
 *       - authorization_code: the code of the client, not used yet (a second use revokes its authorization, it was
 *         stolen), not expired; redirect_uri identical to the one of the authorization request; code_verifier of the
 *         PKCE challenge (S256); resource, when given, identical to the one of the authorization (RFC 8707);
 *       - refresh_token: rotation, a refresh token is used once and replaced by a new one, valid for the lifetime
 *         of the refresh tokens from now (sliding); a second use revokes the authorization (the family of the
 *         tokens); scope, when given, among the scopes of the token;
 *     every refused code or token gives invalid_grant (RFC 6749, section 5.2), as the code or refresh token of a
 *     user who is not active anymore (User::getIsActive(); the client is then not marked as used);
 *   - revoke(): the revocation endpoint (RFC 7009): an access token is revoked; a refresh token revokes its
 *     authorization (its tokens included);
 *   - revokeAuthorization(): an authorization and its tokens ("connected applications" of "my account").
 *
 * The codes and tokens are opaque random values (OAuthTokenGenerator): only their SHA-256 is stored. A refresh
 * token is given only to a client registered with the grant type refresh_token.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TokenService
{
  public const string GRANT_AUTHORIZATION_CODE = 'authorization_code';

  public const string GRANT_REFRESH_TOKEN = 'refresh_token';

  /**
   * TokenService constructor
   *
   * @param McpOAuthClientEntityManager        $clients
   * @param McpOAuthAuthorizationEntityManager $authorizations
   * @param McpOAuthCodeEntityManager          $codes
   * @param McpOAuthTokenEntityManager         $tokens
   * @param OAuthTokenGenerator                $generator
   * @param int                                $accessTokenLifetime  Seconds
   * @param int                                $refreshTokenLifetime Seconds
   * @param int                                $codeLifetime         Seconds
   * @param ClockInterface|null                $clock
   */
  public function __construct(
    private readonly McpOAuthClientEntityManager $clients,
    private readonly McpOAuthAuthorizationEntityManager $authorizations,
    private readonly McpOAuthCodeEntityManager $codes,
    private readonly McpOAuthTokenEntityManager $tokens,
    private readonly OAuthTokenGenerator $generator,
    private readonly int $accessTokenLifetime = 3600,
    private readonly int $refreshTokenLifetime = 2592000,
    private readonly int $codeLifetime = 60,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * approve
   * The consent of the user to an authorization request: saves the authorization and its code.
   *
   * @param AuthorizationRequest $request
   * @param UserInterface        $user
   * @param list<string>         $scopes  Scopes granted by the user, among the scopes asked for
   *
   * @return string The authorization code, sent to the client once
   *
   * @throws \LogicException when an entity does not implement its interface
   * @throws RandomException when no source of randomness is available
   */
  public function approve(AuthorizationRequest $request, UserInterface $user, array $scopes): string
  {
    $now = $this->now();
    $scopes = Scope::resourceScopes(array_values(array_intersect($scopes, $request->scopes)));
    $authorization = $this->authorizations->create();
    if (!$authorization instanceof McpOAuthAuthorizationInterface)
    {
      throw new \LogicException(\sprintf('The OAuth authorization entity must implement %s.', McpOAuthAuthorizationInterface::class));
    }
    $authorization->setUser($user)
      ->setClient($request->client)
      ->setScopes($scopes)
      ->setResource($request->resource)
      ->setCreatedAt($now);
    $this->authorizations->update($authorization, false);

    $code = $this->generator->generate(OAuthTokenGenerator::PREFIX_CODE);
    $entity = $this->codes->create();
    if (!$entity instanceof McpOAuthCodeInterface)
    {
      throw new \LogicException(\sprintf('The OAuth code entity must implement %s.', McpOAuthCodeInterface::class));
    }
    $entity->setAuthorization($authorization)
      ->setCodeHash($this->generator->hash($code))
      ->setRedirectUri($request->redirectUri)
      ->setCodeChallenge($request->codeChallenge)
      ->setScopes($scopes)
      ->setCreatedAt($now)
      ->setExpiresAt($now->modify(\sprintf('+%d seconds', $this->codeLifetime)));
    $this->codes->update($entity, false);
    $request->client->setLastUsedAt($now);
    $this->clients->update($request->client);

    return $code;
  }

  /**
   * token
   * The token endpoint.
   *
   * @param array<array-key, mixed> $parameters Body of the request (application/x-www-form-urlencoded)
   *
   * @return array<string, int|string> The token response (RFC 6749, section 5.1)
   *
   * @throws OAuthException
   * @throws RandomException when no source of randomness is available
   */
  public function token(array $parameters): array
  {
    $client = $this->client($parameters);

    return match (self::string($parameters, 'grant_type'))
    {
      self::GRANT_AUTHORIZATION_CODE => $this->exchangeCode($client, $parameters),
      self::GRANT_REFRESH_TOKEN => $this->refresh($client, $parameters),
      null => throw new OAuthException(OAuthException::INVALID_REQUEST, 'grant_type is required.'),
      default => throw new OAuthException(OAuthException::UNSUPPORTED_GRANT_TYPE, 'Only the grant types authorization_code and refresh_token are supported.'),
    };
  }

  /**
   * revoke
   * The revocation endpoint (RFC 7009). An unknown token is not an error.
   *
   * @param array<array-key, mixed> $parameters Body of the request (application/x-www-form-urlencoded)
   *
   * @return void
   *
   * @throws OAuthException when the client is unknown, the token is missing or belongs to another client
   */
  public function revoke(array $parameters): void
  {
    $client = $this->client($parameters);
    $value = self::string($parameters, 'token') ?? throw new OAuthException(OAuthException::INVALID_REQUEST, 'token is required.');
    $token = null;
    foreach ([OAuthTokenGenerator::PREFIX_ACCESS => McpOAuthTokenInterface::TYPE_ACCESS, OAuthTokenGenerator::PREFIX_REFRESH => McpOAuthTokenInterface::TYPE_REFRESH] as $prefix => $type)
    {
      if ($this->generator->isWellFormed($value, $prefix))
      {
        $token = $this->tokenRepository()->retrieveByHash($this->generator->hash($value), $type);
      }
    }
    if (null === $token)
    {
      return;
    }
    if ($token->getAuthorization()->getClient()->getId() !== $client->getId())
    {
      throw new OAuthException(OAuthException::UNAUTHORIZED_CLIENT, 'The token was not issued to this client.');
    }
    if (McpOAuthTokenInterface::TYPE_REFRESH === $token->getType())
    {
      $this->revokeAuthorization($token->getAuthorization());

      return;
    }
    if (null === $token->getRevokedAt())
    {
      $token->setRevokedAt($this->now());
      $this->tokens->update($token);
    }
  }

  /**
   * revokeAuthorization
   * Revokes an authorization and its tokens.
   *
   * @param McpOAuthAuthorizationInterface $authorization
   *
   * @return bool False when the authorization was already revoked
   */
  public function revokeAuthorization(McpOAuthAuthorizationInterface $authorization): bool
  {
    $now = $this->now();
    $this->tokenRepository()->revokeByAuthorization($authorization, $now);
    if (null !== $authorization->getRevokedAt())
    {
      return false;
    }
    $authorization->setRevokedAt($now);
    $this->authorizations->update($authorization);

    return true;
  }

  /**
   * exchangeCode
   *
   * @param McpOAuthClientInterface $client
   * @param array<array-key, mixed> $parameters
   *
   * @return array<string, int|string>
   *
   * @throws OAuthException
   * @throws \LogicException when the repository of the codes is not McpOAuthCodeRepository
   * @throws RandomException when no source of randomness is available
   */
  private function exchangeCode(McpOAuthClientInterface $client, array $parameters): array
  {
    $value = self::string($parameters, 'code') ?? throw new OAuthException(OAuthException::INVALID_REQUEST, 'code is required.');
    $repository = $this->codes->getRepository() ?? throw new \LogicException(\sprintf('The repository of the OAuth codes must be %s.', McpOAuthCodeRepository::class));
    $code = $this->generator->isWellFormed($value, OAuthTokenGenerator::PREFIX_CODE) ? $repository->retrieveByHash($this->generator->hash($value)) : null;
    if (null === $code || $code->getAuthorization()->getClient()->getId() !== $client->getId())
    {
      throw self::invalidGrant('The authorization code is not valid.');
    }
    $authorization = $code->getAuthorization();
    $now = $this->now();
    // Used once, whatever the result: a second use means that the code was stolen
    if (null !== $code->getUsedAt() || !$repository->markUsed($code, $now))
    {
      $this->revokeAuthorization($authorization);

      throw self::invalidGrant('The authorization code was already used: its authorization is revoked.');
    }
    if ($code->getExpiresAt() <= $now || !$authorization->isActive() || !$authorization->getUser()->getIsActive())
    {
      throw self::invalidGrant('The authorization code is expired or revoked.');
    }
    if (self::string($parameters, 'redirect_uri') !== $code->getRedirectUri())
    {
      throw self::invalidGrant('redirect_uri is not the redirect URI of the authorization request.');
    }
    if (!self::verifies(self::string($parameters, 'code_verifier'), $code->getCodeChallenge()))
    {
      throw self::invalidGrant('code_verifier does not match the code challenge.');
    }
    $this->checkResource($parameters, $authorization);

    return $this->issue($authorization, $code->getScopes(), $now);
  }

  /**
   * refresh
   *
   * @param McpOAuthClientInterface $client
   * @param array<array-key, mixed> $parameters
   *
   * @return array<string, int|string>
   *
   * @throws OAuthException
   * @throws RandomException when no source of randomness is available
   */
  private function refresh(McpOAuthClientInterface $client, array $parameters): array
  {
    $value = self::string($parameters, 'refresh_token') ?? throw new OAuthException(OAuthException::INVALID_REQUEST, 'refresh_token is required.');
    $repository = $this->tokenRepository();
    $token = $this->generator->isWellFormed($value, OAuthTokenGenerator::PREFIX_REFRESH) ? $repository->retrieveByHash($this->generator->hash($value), McpOAuthTokenInterface::TYPE_REFRESH) : null;
    if (null === $token || $token->getAuthorization()->getClient()->getId() !== $client->getId())
    {
      throw self::invalidGrant('The refresh token is not valid.');
    }
    $authorization = $token->getAuthorization();
    $now = $this->now();
    if (null !== $token->getUsedAt())
    {
      // A refresh token already replaced: it was stolen, its family is revoked
      $this->revokeAuthorization($authorization);

      throw self::invalidGrant('The refresh token was already used: its authorization is revoked.');
    }
    if (!$token->isValid($now) || !$authorization->getUser()->getIsActive())
    {
      throw self::invalidGrant('The refresh token is expired or revoked.');
    }
    $requested = self::string($parameters, 'scope');
    $scopes = $token->getScopes();
    if (null !== $requested)
    {
      $asked = Scope::parse($requested);
      $scopes = Scope::resourceScopes($asked);
      if ([] !== array_diff($asked, [...$token->getScopes(), Scope::OFFLINE_ACCESS]) || [] === $scopes)
      {
        throw new OAuthException(OAuthException::INVALID_SCOPE, 'The scopes must be among the scopes of the refresh token.');
      }
    }
    $this->checkResource($parameters, $authorization);
    if (!$repository->markUsed($token, $now))
    {
      $this->revokeAuthorization($authorization);

      throw self::invalidGrant('The refresh token was already used: its authorization is revoked.');
    }

    return $this->issue($authorization, $scopes, $now);
  }

  /**
   * issue
   * A new access token, and a new refresh token when the client has the grant type refresh_token.
   *
   * @param McpOAuthAuthorizationInterface $authorization
   * @param list<string>                   $scopes
   * @param \DateTimeImmutable             $now
   *
   * @return array<string, int|string>
   *
   * @throws RandomException when no source of randomness is available
   */
  private function issue(McpOAuthAuthorizationInterface $authorization, array $scopes, \DateTimeImmutable $now): array
  {
    $response = [
      'access_token' => $this->create($authorization, McpOAuthTokenInterface::TYPE_ACCESS, $scopes, $now, $this->accessTokenLifetime),
      'token_type' => 'Bearer',
      'expires_in' => $this->accessTokenLifetime,
      'scope' => Scope::format($scopes),
    ];
    $client = $authorization->getClient();
    if ($client->hasGrantType(self::GRANT_REFRESH_TOKEN))
    {
      $response['refresh_token'] = $this->create($authorization, McpOAuthTokenInterface::TYPE_REFRESH, $scopes, $now, $this->refreshTokenLifetime);
    }
    $client->setLastUsedAt($now);
    $this->clients->update($client);

    return $response;
  }

  /**
   * create
   *
   * @param McpOAuthAuthorizationInterface $authorization
   * @param string                         $type
   * @param list<string>                   $scopes
   * @param \DateTimeImmutable             $now
   * @param int                            $lifetime      Seconds
   *
   * @return string The token
   *
   * @throws \LogicException when the entity of the tokens does not implement McpOAuthTokenInterface
   * @throws RandomException when no source of randomness is available
   */
  private function create(McpOAuthAuthorizationInterface $authorization, string $type, array $scopes, \DateTimeImmutable $now, int $lifetime): string
  {
    $token = $this->generator->generate(McpOAuthTokenInterface::TYPE_ACCESS === $type ? OAuthTokenGenerator::PREFIX_ACCESS : OAuthTokenGenerator::PREFIX_REFRESH);
    $entity = $this->tokens->create();
    if (!$entity instanceof McpOAuthTokenInterface)
    {
      throw new \LogicException(\sprintf('The OAuth token entity must implement %s.', McpOAuthTokenInterface::class));
    }
    $entity->setAuthorization($authorization)
      ->setType($type)
      ->setTokenHash($this->generator->hash($token))
      ->setTokenPrefix($this->generator->displayPrefix($token))
      ->setScopes($scopes)
      ->setCreatedAt($now)
      ->setExpiresAt($now->modify(\sprintf('+%d seconds', $lifetime)));
    $this->tokens->update($entity, false);

    return $token;
  }

  /**
   * client
   * The client of a request of the token or revocation endpoint (client_id, a public client).
   *
   * @param array<array-key, mixed> $parameters
   *
   * @return McpOAuthClientInterface
   *
   * @throws OAuthException invalid_client
   */
  private function client(array $parameters): McpOAuthClientInterface
  {
    $clientId = self::string($parameters, 'client_id');
    $client = null !== $clientId ? $this->clients->getRepository()?->retrieveByClientId($clientId) : null;

    return $client ?? throw new OAuthException(OAuthException::INVALID_CLIENT, 'The client is unknown.', Response::HTTP_UNAUTHORIZED);
  }

  /**
   * checkResource
   *
   * @param array<array-key, mixed>        $parameters
   * @param McpOAuthAuthorizationInterface $authorization
   *
   * @return void
   *
   * @throws OAuthException invalid_target when the resource is not the one of the authorization
   */
  private function checkResource(array $parameters, McpOAuthAuthorizationInterface $authorization): void
  {
    $resource = $parameters['resource'] ?? null;
    if (null !== $resource && (!\is_string($resource) || !OAuthEndpoints::isSameResource($resource, $authorization->getResource())))
    {
      throw new OAuthException(OAuthException::INVALID_TARGET, 'The resource is not the resource of the authorization.');
    }
  }

  /**
   * verifies
   * PKCE S256: BASE64URL(SHA256(code_verifier)) is the challenge.
   *
   * @param string|null $verifier
   * @param string      $challenge
   *
   * @return bool
   */
  private static function verifies(#[\SensitiveParameter] ?string $verifier, string $challenge): bool
  {
    if (null === $verifier || 1 !== preg_match('/^[A-Za-z0-9\-._~]{43,128}$/D', $verifier))
    {
      return false;
    }

    return hash_equals($challenge, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
  }

  /**
   * invalidGrant
   *
   * @param string $description
   *
   * @return OAuthException
   */
  private static function invalidGrant(string $description): OAuthException
  {
    return new OAuthException(OAuthException::INVALID_GRANT, $description);
  }

  /**
   * tokenRepository
   *
   * @return McpOAuthTokenRepository
   *
   * @throws \LogicException when the repository of the tokens is not McpOAuthTokenRepository
   */
  private function tokenRepository(): McpOAuthTokenRepository
  {
    return $this->tokens->getRepository() ?? throw new \LogicException(\sprintf('The repository of the OAuth tokens must be %s.', McpOAuthTokenRepository::class));
  }

  /**
   * now
   *
   * @return \DateTimeImmutable
   */
  private function now(): \DateTimeImmutable
  {
    return $this->clock?->now() ?? new \DateTimeImmutable();
  }

  /**
   * string
   *
   * @param array<array-key, mixed> $parameters
   * @param string                  $name
   *
   * @return string|null
   */
  private static function string(array $parameters, string $name): ?string
  {
    $value = $parameters[$name] ?? null;

    return \is_string($value) && '' !== $value ? $value : null;
  }
}
