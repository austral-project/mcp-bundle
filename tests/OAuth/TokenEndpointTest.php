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

namespace Austral\McpBundle\Tests\OAuth;

use Austral\McpBundle\Entity\Interfaces\McpOAuthTokenInterface;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthClient;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthCode;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthToken;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Austral Token Endpoint Test.
 *
 * The token endpoint: a form (application/x-www-form-urlencoded); the code is used once (a second use revokes the
 * authorization and its tokens), within 60 seconds, by its client, with the redirect URI and the resource of the
 * authorization request and the verifier of its PKCE challenge; the refresh tokens rotate (a second use of a
 * refresh token revokes its family); every code or refresh token refused gives invalid_grant, as the ones of a user
 * who is not active anymore. Only the hashes of the tokens are stored. The revocation endpoint (RFC 7009).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TokenEndpointTest extends OAuthTestCase
{
  public function testTheCodeGivesTheTokens(): void
  {
    $clientId = $this->newClient();

    $tokens = $this->tokens($clientId);

    self::assertSame(['access_token', 'token_type', 'expires_in', 'scope', 'refresh_token'], array_keys($tokens));
    self::assertIsString($tokens['access_token']);
    self::assertIsString($tokens['refresh_token']);
    self::assertMatchesRegularExpression('/^austral_oat_[0-9a-f]{64}$/', $tokens['access_token']);
    self::assertMatchesRegularExpression('/^austral_ort_[0-9a-f]{64}$/', $tokens['refresh_token']);
    $response = $this->client->getResponse();
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    self::assertSame('application/json', $response->headers->get('Content-Type'));
    // Only the hashes are stored
    $stored = $this->oauthTokens();
    self::assertCount(2, $stored);
    $hashes = array_map(static fn (McpOAuthTokenInterface $token): string => $token->getTokenHash(), $stored);
    self::assertContains(hash('sha256', $tokens['access_token']), $hashes);
    self::assertContains(hash('sha256', $tokens['refresh_token']), $hashes);
    foreach ($stored as $token)
    {
      $lifetime = $token->getExpiresAt()->getTimestamp() - $token->getCreatedAt()->getTimestamp();
      self::assertSame(McpOAuthTokenInterface::TYPE_ACCESS === $token->getType() ? 3600 : 2592000, $lifetime);
    }
  }

  public function testAClientWithoutTheGrantTypeRefreshTokenGetsNoRefreshToken(): void
  {
    [, $registered] = $this->register(['redirect_uris' => [self::REDIRECT_URI], 'grant_types' => ['authorization_code']]);
    self::assertIsString($registered['client_id']);

    $tokens = $this->tokens($registered['client_id']);

    self::assertArrayNotHasKey('refresh_token', $tokens);
  }

  /**
   * invalidExchanges
   * A change of the exchange of a valid code: invalid_grant.
   *
   * @return iterable<string, array{array<string, string|null>}>
   */
  public static function invalidExchanges(): iterable
  {
    yield 'wrong verifier' => [['code_verifier' => str_repeat('a', 43)]];
    yield 'verifier too short' => [['code_verifier' => 'short']];
    yield 'no verifier' => [['code_verifier' => null]];
    yield 'challenge as verifier (plain)' => [['code_verifier' => '__challenge__']];
    yield 'another redirect URI' => [['redirect_uri' => 'https://claude.ai/other']];
    yield 'no redirect URI' => [['redirect_uri' => null]];
    yield 'unknown code' => [['code' => 'austral_oac_'.str_repeat('0', 64)]];
    yield 'malformed code' => [['code' => 'not-a-code']];
  }

  /**
   * @param array<string, string|null> $overrides
   */
  #[DataProvider('invalidExchanges')]
  public function testAnInvalidExchangeIsAnInvalidGrant(array $overrides): void
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId);
    $challenge = $this->codes()[0]->getCodeChallenge();
    $parameters = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId, 'code_verifier' => $verifier];
    foreach ($overrides as $name => $value)
    {
      if (null === $value)
      {
        unset($parameters[$name]);
        continue;
      }
      $parameters[$name] = '__challenge__' === $value ? $challenge : $value;
    }

    [$status, $body] = $this->tokenRequest($parameters);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
    self::assertSame([], $this->oauthTokens());
  }

  public function testAnExpiredCodeIsAnInvalidGrant(): void
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId);
    $entity = $this->codes()[0];
    $this->doctrine()->createQuery('UPDATE '.McpOAuthCode::class.' code SET code.expiresAt = :past WHERE code.id = :id')
      ->setParameter('past', new \DateTimeImmutable('-1 second'))
      ->setParameter('id', $entity->getId())
      ->execute();
    $this->doctrine()->clear();

    [$status, $body] = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId, 'code_verifier' => $verifier]);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
  }

  public function testACodeIsUsedOnceAndItsReuseRevokesTheAuthorization(): void
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId);
    $parameters = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId, 'code_verifier' => $verifier];
    [$status, $tokens] = $this->tokenRequest($parameters);
    self::assertSame(200, $status);
    self::assertIsString($tokens['access_token']);
    self::assertIsString($tokens['refresh_token']);
    self::assertSame(200, $this->mcp($tokens['access_token'], 'tools/list')[0]);

    [$status, $body] = $this->tokenRequest($parameters);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
    // The code was stolen: the authorization and the tokens given with it are revoked
    self::assertNotNull($this->authorizations()[0]->getRevokedAt());
    foreach ($this->oauthTokens() as $token)
    {
      self::assertNotNull($token->getRevokedAt());
    }
    self::assertSame(401, $this->mcp($tokens['access_token'], 'tools/list')[0]);
    self::assertSame('invalid_grant', $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])[1]['error']);
  }

  public function testAFailedExchangeUsesTheCode(): void
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId);
    $parameters = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId];

    self::assertSame('invalid_grant', $this->tokenRequest($parameters + ['code_verifier' => str_repeat('b', 43)])[1]['error']);
    [$status, $body] = $this->tokenRequest($parameters + ['code_verifier' => $verifier]);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
    self::assertSame([], $this->oauthTokens());
  }

  public function testTheCodeOfAnotherClientIsAnInvalidGrant(): void
  {
    $clientId = $this->newClient();
    $other = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId);

    [$status, $body] = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $other, 'code_verifier' => $verifier]);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
    // Not used: its client still gets its tokens
    self::assertSame(200, $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId, 'code_verifier' => $verifier])[0]);
  }

  public function testTheResourceIsTheResourceOfTheAuthorization(): void
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId);

    [$status, $body] = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId, 'code_verifier' => $verifier, 'resource' => 'https://evil.example.com/mcp']);

    self::assertSame(400, $status);
    self::assertSame('invalid_target', $body['error']);
    self::assertSame([], $this->oauthTokens());
  }

  public function testTheResourceMayBeOmitted(): void
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId);

    [$status] = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId, 'code_verifier' => $verifier]);

    self::assertSame(200, $status);
  }

  public function testTheBodyIsAForm(): void
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId);
    $parameters = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId, 'code_verifier' => $verifier];

    $this->client->request('POST', self::TOKEN, [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($parameters));

    self::assertResponseStatusCodeSame(400);
    self::assertSame('invalid_request', json_decode((string) $this->client->getResponse()->getContent(), true)['error'] ?? null);
    // The form, with a charset, is accepted
    $this->client->request('POST', self::TOKEN, $parameters, [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8']);
    self::assertResponseIsSuccessful();
  }

  /**
   * invalidRequests
   *
   * @return iterable<string, array{array<string, string>, int, string}>
   */
  public static function invalidRequests(): iterable
  {
    yield 'no client' => [['grant_type' => 'authorization_code'], 401, 'invalid_client'];
    yield 'unknown client' => [['grant_type' => 'authorization_code', 'client_id' => 'austral_ocl_unknown'], 401, 'invalid_client'];
    yield 'no grant type' => [['client_id' => '__client__'], 400, 'invalid_request'];
    yield 'password' => [['grant_type' => 'password', 'client_id' => '__client__', 'username' => 'root', 'password' => 'secret'], 400, 'unsupported_grant_type'];
    yield 'client credentials' => [['grant_type' => 'client_credentials', 'client_id' => '__client__'], 400, 'unsupported_grant_type'];
    yield 'no code' => [['grant_type' => 'authorization_code', 'client_id' => '__client__'], 400, 'invalid_request'];
    yield 'no refresh token' => [['grant_type' => 'refresh_token', 'client_id' => '__client__'], 400, 'invalid_request'];
  }

  /**
   * @param array<string, string> $parameters
   */
  #[DataProvider('invalidRequests')]
  public function testTheErrorsOfTheRequest(array $parameters, int $status, string $error): void
  {
    $clientId = $this->newClient();
    $parameters = array_map(static fn (string $value): string => '__client__' === $value ? $clientId : $value, $parameters);

    [$actualStatus, $body] = $this->tokenRequest($parameters);

    self::assertSame($status, $actualStatus);
    self::assertSame($error, $body['error']);
    self::assertIsString($body['error_description']);
  }

  public function testTheRefreshTokensRotate(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['refresh_token']);

    [$status, $refreshed] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId]);

    self::assertSame(200, $status);
    self::assertIsString($refreshed['access_token']);
    self::assertIsString($refreshed['refresh_token']);
    self::assertNotSame($tokens['access_token'], $refreshed['access_token']);
    self::assertNotSame($tokens['refresh_token'], $refreshed['refresh_token']);
    self::assertSame('mcp:read mcp:write', $refreshed['scope']);
    self::assertSame(200, $this->mcp($refreshed['access_token'], 'tools/list')[0]);
    // The new refresh token works again
    [$status, $again] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refreshed['refresh_token'], 'client_id' => $clientId]);
    self::assertSame(200, $status);
    self::assertIsString($again['refresh_token']);
  }

  public function testTheReuseOfARefreshTokenRevokesItsFamily(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['refresh_token']);
    [, $refreshed] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId]);
    self::assertIsString($refreshed['access_token']);
    self::assertIsString($refreshed['refresh_token']);

    // The old refresh token again: it was stolen
    [$status, $body] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId]);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
    self::assertNotNull($this->authorizations()[0]->getRevokedAt());
    // The whole family is revoked: the new tokens too
    self::assertSame(401, $this->mcp($refreshed['access_token'], 'tools/list')[0]);
    self::assertSame('invalid_grant', $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refreshed['refresh_token'], 'client_id' => $clientId])[1]['error']);
  }

  public function testAnAccessTokenIsNotARefreshToken(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['access_token']);

    [$status, $body] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['access_token'], 'client_id' => $clientId]);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
  }

  public function testTheRefreshTokenOfAnotherClientIsAnInvalidGrant(): void
  {
    $clientId = $this->newClient();
    $other = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['refresh_token']);

    self::assertSame('invalid_grant', $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $other])[1]['error']);
    // Not used: its client still refreshes it
    self::assertSame(200, $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])[0]);
  }

  public function testAnExpiredRefreshTokenIsAnInvalidGrant(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['refresh_token']);
    $this->doctrine()->createQuery('UPDATE '.McpOAuthToken::class.' token SET token.expiresAt = :past')
      ->setParameter('past', new \DateTimeImmutable('-1 second'))
      ->execute();
    $this->doctrine()->clear();

    self::assertSame('invalid_grant', $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])[1]['error']);
    self::assertSame(401, $this->mcp((string) $tokens['access_token'], 'tools/list')[0]);
  }

  public function testTheCodeOfADisabledUserIsAnInvalidGrant(): void
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId, 'editor');
    $this->disable('editor');

    [$status, $body] = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::REDIRECT_URI, 'client_id' => $clientId, 'code_verifier' => $verifier, 'resource' => self::RESOURCE]);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
    self::assertSame([], $this->oauthTokens());
    self::assertNull($this->clientLastUsedAt($clientId));
  }

  public function testTheRefreshTokenOfADisabledUserIsAnInvalidGrant(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId, 'editor');
    self::assertIsString($tokens['refresh_token']);
    $this->disable('editor');
    $parameters = ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId];

    [$status, $body] = $this->tokenRequest($parameters);

    self::assertSame(400, $status);
    self::assertSame('invalid_grant', $body['error']);
    self::assertCount(2, $this->oauthTokens());
    self::assertNull($this->clientLastUsedAt($clientId));
    // Not used: the user active again, the client refreshes it
    $this->findUser('editor')->setIsActive(true);
    $this->doctrine()->flush();
    self::assertSame(200, $this->tokenRequest($parameters)[0]);
  }

  public function testTheScopeOfARefreshMayBeNarrower(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['refresh_token']);

    [$status, $narrow] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId, 'scope' => 'mcp:read offline_access']);

    self::assertSame(200, $status);
    self::assertSame('mcp:read', $narrow['scope']);
    self::assertIsString($narrow['refresh_token']);
    // Never broader again
    [$status, $body] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $narrow['refresh_token'], 'client_id' => $clientId, 'scope' => 'mcp:read mcp:write']);
    self::assertSame(400, $status);
    self::assertSame('invalid_scope', $body['error']);
  }

  public function testTheResourceOfARefresh(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['refresh_token']);

    [$status, $body] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId, 'resource' => 'https://evil.example.com/mcp']);

    self::assertSame(400, $status);
    self::assertSame('invalid_target', $body['error']);
    // Not used
    self::assertSame(200, $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId, 'resource' => self::RESOURCE])[0]);
  }

  public function testTheRevocationOfAnAccessToken(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['access_token']);
    self::assertIsString($tokens['refresh_token']);

    $this->client->request('POST', '/mcp/oauth/revoke', ['token' => $tokens['access_token'], 'token_type_hint' => 'access_token', 'client_id' => $clientId]);

    self::assertResponseIsSuccessful();
    self::assertSame(401, $this->mcp($tokens['access_token'], 'tools/list')[0]);
    // The authorization and its refresh token are kept
    self::assertNull($this->authorizations()[0]->getRevokedAt());
    self::assertSame(200, $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId])[0]);
  }

  public function testTheRevocationOfARefreshTokenRevokesTheAuthorization(): void
  {
    $clientId = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['access_token']);
    self::assertIsString($tokens['refresh_token']);

    $this->client->request('POST', '/mcp/oauth/revoke', ['token' => $tokens['refresh_token'], 'client_id' => $clientId]);

    self::assertResponseIsSuccessful();
    self::assertNotNull($this->authorizations()[0]->getRevokedAt());
    self::assertSame(401, $this->mcp($tokens['access_token'], 'tools/list')[0]);
  }

  public function testTheRevocationOfAnUnknownTokenIsNotAnError(): void
  {
    $clientId = $this->newClient();

    $this->client->request('POST', '/mcp/oauth/revoke', ['token' => 'austral_oat_'.str_repeat('0', 64), 'client_id' => $clientId]);
    self::assertResponseIsSuccessful();
    $this->client->request('POST', '/mcp/oauth/revoke', ['token' => 'anything', 'client_id' => $clientId]);
    self::assertResponseIsSuccessful();
  }

  public function testTheRevocationOfTheTokenOfAnotherClientIsRefused(): void
  {
    $clientId = $this->newClient();
    $other = $this->newClient();
    $tokens = $this->tokens($clientId);
    self::assertIsString($tokens['access_token']);

    [$status, $body] = $this->tokenRequest(['token' => $tokens['access_token'], 'client_id' => $other], '/mcp/oauth/revoke');

    self::assertSame(400, $status);
    self::assertSame('unauthorized_client', $body['error']);
    self::assertSame(200, $this->mcp($tokens['access_token'], 'tools/list')[0]);
  }

  /**
   * disable
   * The user is not active anymore, and no client has been used since.
   *
   * @param string $username
   *
   * @return void
   */
  private function disable(string $username): void
  {
    $this->findUser($username)->setIsActive(false);
    $this->doctrine()->flush();
    $this->doctrine()->createQuery('UPDATE '.McpOAuthClient::class.' client SET client.lastUsedAt = NULL')->execute();
    $this->doctrine()->clear();
  }

  /**
   * clientLastUsedAt
   *
   * @param string $clientId
   *
   * @return \DateTimeImmutable|null
   */
  private function clientLastUsedAt(string $clientId): ?\DateTimeImmutable
  {
    $this->doctrine()->clear();
    $client = $this->doctrine()->getRepository(McpOAuthClient::class)->findOneBy(['clientId' => $clientId]);
    self::assertInstanceOf(McpOAuthClient::class, $client);

    return $client->getLastUsedAt();
  }
}
