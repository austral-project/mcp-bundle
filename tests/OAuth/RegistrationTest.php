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

use Austral\McpBundle\Controller\OAuth\RegistrationController;
use Austral\McpBundle\Entity\Interfaces\McpOAuthClientInterface;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthClient;
use Austral\McpBundle\Tests\Fixtures\McpKernel;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Austral Registration Test.
 *
 * Dynamic Client Registration (RFC 7591): a public client only (no secret), redirect URIs HTTPS or loopback, without
 * fragment, on a host allowed by the site; the metadata registered are given back; the registrations are limited by
 * client IP (the full IPv4 address, the /64 network of an IPv6 address).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RegistrationTest extends OAuthTestCase
{
  public function testAClientIsRegistered(): void
  {
    [$status, $body] = $this->register([
      'client_name' => 'Claude',
      'redirect_uris' => [self::REDIRECT_URI, 'http://localhost/callback'],
      'grant_types' => ['authorization_code', 'refresh_token'],
      'response_types' => ['code'],
      'token_endpoint_auth_method' => 'none',
      'scope' => 'mcp:read mcp:write',
    ]);

    self::assertSame(201, $status);
    self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    self::assertIsString($body['client_id']);
    self::assertMatchesRegularExpression('/^austral_ocl_[0-9a-f]{32}$/', $body['client_id']);
    self::assertIsInt($body['client_id_issued_at']);
    unset($body['client_id'], $body['client_id_issued_at']);
    self::assertSame([
      'client_name' => 'Claude',
      'redirect_uris' => [self::REDIRECT_URI, 'http://localhost/callback'],
      'grant_types' => ['authorization_code', 'refresh_token'],
      'response_types' => ['code'],
      'token_endpoint_auth_method' => 'none',
    ], $body);
    self::assertArrayNotHasKey('client_secret', $body);

    $clients = $this->doctrine()->getRepository(McpOAuthClient::class)->findAll();
    self::assertCount(1, $clients);
    self::assertSame(McpOAuthClientInterface::SOURCE_DCR, $clients[0]->getSource());
  }

  public function testTheDefaultGrantTypesGiveARefreshToken(): void
  {
    [$status, $body] = $this->register(['redirect_uris' => [self::REDIRECT_URI]]);

    self::assertSame(201, $status);
    self::assertSame(['authorization_code', 'refresh_token'], $body['grant_types']);
    self::assertArrayNotHasKey('client_name', $body);
  }

  /**
   * invalidRedirectUris
   *
   * @return iterable<string, array{mixed}>
   */
  public static function invalidRedirectUris(): iterable
  {
    yield 'none' => [[]];
    yield 'not a list' => ['https://claude.ai/api/mcp/auth_callback'];
    yield 'HTTP on a public host' => [['http://claude.ai/api/mcp/auth_callback']];
    yield 'host not allowed' => [['https://evil.example.com/callback']];
    yield 'sub-domain of an allowed host' => [['https://evil.claude.ai/callback']];
    yield 'fragment' => [['https://claude.ai/api/mcp/auth_callback#fragment']];
    yield 'empty fragment' => [['https://claude.ai/api/mcp/auth_callback#']];
    yield 'other scheme' => [['claude://callback']];
    yield 'relative' => [['/callback']];
    yield 'user' => [['https://user@claude.ai/callback']];
    yield 'one invalid among valid ones' => [[self::REDIRECT_URI, 'https://evil.example.com/callback']];
    yield 'too many' => [array_fill(0, 11, self::REDIRECT_URI)];
  }

  #[DataProvider('invalidRedirectUris')]
  public function testAnInvalidRedirectUriIsRefused(mixed $redirectUris): void
  {
    [$status, $body] = $this->register(['redirect_uris' => $redirectUris, 'client_name' => 'Evil']);

    self::assertSame(400, $status);
    self::assertSame('invalid_redirect_uri', $body['error']);
    self::assertSame([], $this->doctrine()->getRepository(McpOAuthClient::class)->findAll());
  }

  public function testALoopbackRedirectUriOnAnyPort(): void
  {
    [$status] = $this->register(['redirect_uris' => ['http://localhost:51234/callback', 'http://127.0.0.1/callback']]);

    self::assertSame(201, $status);
  }

  /**
   * invalidMetadata
   *
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidMetadata(): iterable
  {
    yield 'confidential client' => [['token_endpoint_auth_method' => 'client_secret_basic']];
    yield 'client credentials' => [['grant_types' => ['client_credentials']]];
    yield 'implicit' => [['grant_types' => ['authorization_code', 'implicit']]];
    yield 'refresh token without code' => [['grant_types' => ['refresh_token']]];
    yield 'token response' => [['response_types' => ['token']]];
    yield 'unknown scope' => [['scope' => 'mcp:read admin']];
    yield 'name too long' => [['client_name' => str_repeat('a', 101)]];
    yield 'name not a string' => [['client_name' => ['Claude']]];
  }

  /**
   * @param array<string, mixed> $metadata
   */
  #[DataProvider('invalidMetadata')]
  public function testInvalidMetadataAreRefused(array $metadata): void
  {
    [$status, $body] = $this->register($metadata + ['redirect_uris' => [self::REDIRECT_URI]]);

    self::assertSame(400, $status);
    self::assertSame('invalid_client_metadata', $body['error']);
  }

  /**
   * invalidBodies
   * (A JSON list or string is sent as text: HttpListener of http-bundle fails on it as JSON, before the controller.)
   *
   * @return iterable<string, array{string, string}>
   */
  public static function invalidBodies(): iterable
  {
    yield 'not JSON' => ['redirect_uris=https://claude.ai/api/mcp/auth_callback', 'application/json'];
    yield 'a list' => ['["https://claude.ai/api/mcp/auth_callback"]', 'text/plain'];
    yield 'a string' => ['"client"', 'text/plain'];
    yield 'too long' => ['{"redirect_uris": ["https://claude.ai/api/mcp/auth_callback"], "client_name": "'.str_repeat('a', 17000).'"}', 'application/json'];
  }

  #[DataProvider('invalidBodies')]
  public function testTheBodyIsAJsonObject(string $body, string $contentType): void
  {
    [$status, $decoded] = $this->register($body, $contentType);

    self::assertSame(400, $status);
    self::assertSame('invalid_client_metadata', $decoded['error']);
  }

  public function testTheControlCharactersOfTheNameAreRemoved(): void
  {
    [, $body] = $this->register(['redirect_uris' => [self::REDIRECT_URI], 'client_name' => "Claude\u{202E}\n evil"]);

    self::assertSame('Claude  evil', $body['client_name']);
  }

  public function testTheRegistrationsAreLimited(): void
  {
    for ($i = 0; $i < McpKernel::REGISTRATION_LIMIT; ++$i)
    {
      self::assertSame(201, $this->register(['redirect_uris' => [self::REDIRECT_URI]])[0]);
    }

    [$status, $body] = $this->register(['redirect_uris' => [self::REDIRECT_URI]]);

    self::assertSame(429, $status);
    self::assertSame('temporarily_unavailable', $body['error']);
    self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
    self::assertCount(McpKernel::REGISTRATION_LIMIT, $this->doctrine()->getRepository(McpOAuthClient::class)->findAll());
  }

  public function testTheAddressesOfAnIpv6NetworkShareTheirLimit(): void
  {
    for ($i = 0; $i < McpKernel::REGISTRATION_LIMIT; ++$i)
    {
      self::assertSame(201, $this->registerFrom(\sprintf('2001:db8:1:2::%x', $i + 1)), "Registration {$i}");
    }

    // Another address of the same /64: limited; another /64, or an IPv4 address: not limited
    self::assertSame(429, $this->registerFrom('2001:db8:1:2:ffff:ffff:ffff:ffff'));
    self::assertSame(201, $this->registerFrom('2001:db8:1:3::1'));
    self::assertSame(201, $this->registerFrom('192.0.2.10'));
  }

  public function testEachIpv4AddressHasItsOwnLimit(): void
  {
    for ($i = 0; $i < McpKernel::REGISTRATION_LIMIT; ++$i)
    {
      self::assertSame(201, $this->registerFrom('192.0.2.10'));
    }

    self::assertSame(429, $this->registerFrom('192.0.2.10'));
    self::assertSame(201, $this->registerFrom('192.0.2.11'));
  }

  /**
   * limiterKeys
   *
   * @return iterable<string, array{string|null, string}>
   */
  public static function limiterKeys(): iterable
  {
    yield 'IPv4: the full address' => ['192.0.2.10', '192.0.2.10'];
    yield 'IPv6: the /64 network' => ['2001:db8:1:2:aaaa:bbbb:cccc:dddd', '2001:db8:1:2::'];
    yield 'IPv4-mapped IPv6: the full IPv4 address' => ['::ffff:192.0.2.10', '::ffff:192.0.2.10'];
    yield 'no IP' => [null, 'unknown'];
    yield 'not an IP' => ['not-an-ip', 'unknown'];
  }

  #[DataProvider('limiterKeys')]
  public function testTheKeyOfTheLimiter(?string $ip, string $key): void
  {
    self::assertSame($key, RegistrationController::limiterKey($ip));
  }

  public function testARegistrationIsAPost(): void
  {
    $this->client->request('GET', '/mcp/oauth/register');

    self::assertResponseStatusCodeSame(405);
  }

  /**
   * registerFrom
   * A registration sent from a client IP.
   *
   * @param string $ip
   *
   * @return int Status
   */
  private function registerFrom(string $ip): int
  {
    $this->client->request('POST', '/mcp/oauth/register', [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip], (string) json_encode(['redirect_uris' => [self::REDIRECT_URI]]));

    return $this->client->getResponse()->getStatusCode();
  }
}
