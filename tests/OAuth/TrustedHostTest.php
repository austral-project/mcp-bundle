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

use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Trusted Host Test.
 *
 * The URLs of OAuth are computed from the host of the request: without framework.trusted_hosts, Symfony accepts any
 * host (Host or X-Forwarded-Host header), so OAuth is not available (404 on its endpoints, OAuth access tokens
 * refused), except on localhost, 127.0.0.1 and ::1 (development). With framework.trusted_hosts (the application of the
 * tests configures it), OAuth is available on the hosts of the list.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrustedHostTest extends OAuthTestCase
{
  /**
   * Resource of the MCP server on a public host.
   */
  private const string PUBLIC_RESOURCE = 'https://www.example.com/mcp';

  /**
   * tearDown
   * The trusted hosts are a static property of Request: the next kernel sets them again.
   *
   * @return void
   */
  protected function tearDown(): void
  {
    Request::setTrustedHosts([]);
    Request::setTrustedProxies([], 0);
    parent::tearDown();
  }

  /**
   * endpoints
   *
   * @return iterable<string, array{string, string}>
   */
  public static function endpoints(): iterable
  {
    yield 'protected resource' => ['GET', '/.well-known/oauth-protected-resource/mcp'];
    yield 'protected resource at the root' => ['GET', '/.well-known/oauth-protected-resource'];
    yield 'authorization server' => ['GET', '/.well-known/oauth-authorization-server'];
    yield 'registration' => ['POST', '/mcp/oauth/register'];
    yield 'token' => ['POST', '/mcp/oauth/token'];
    yield 'revocation' => ['POST', '/mcp/oauth/revoke'];
    yield 'authorization' => ['GET', '/austral-admin/mcp/authorize'];
  }

  #[DataProvider('endpoints')]
  public function testWithoutTrustedHostsOAuthIsNotFoundOnAPublicHost(string $method, string $path): void
  {
    $this->client->loginUser($this->findUser('root'), 'austral_admin');
    Request::setTrustedHosts([]);

    $this->client->request($method, 'https://www.example.com'.$path);

    self::assertResponseStatusCodeSame(404);
  }

  #[DataProvider('endpoints')]
  public function testWithTrustedHostsOAuthIsAvailableOnAPublicHost(string $method, string $path): void
  {
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request($method, 'https://www.example.com'.$path);

    self::assertNotSame(404, $this->client->getResponse()->getStatusCode());
  }

  public function testWithoutTrustedHostsAnInjectedHostIsRefused(): void
  {
    Request::setTrustedHosts([]);

    $this->client->request('GET', '/.well-known/oauth-authorization-server', [], [], ['HTTP_HOST' => 'attacker.example', 'HTTPS' => 'on']);
    self::assertResponseStatusCodeSame(404);
    self::assertStringNotContainsString('attacker.example', (string) $this->client->getResponse()->getContent());

    $this->client->request('GET', '/.well-known/oauth-protected-resource/mcp', [], [], ['HTTP_HOST' => 'attacker.example', 'HTTPS' => 'on']);
    self::assertResponseStatusCodeSame(404);
    self::assertStringNotContainsString('attacker.example', (string) $this->client->getResponse()->getContent());
  }

  public function testWithoutTrustedHostsAForwardedHostIsRefused(): void
  {
    // A trusted proxy (as the recipe advises it for HTTPS), and a host forwarded by the client
    Request::setTrustedHosts([]);
    Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);

    $this->client->request('GET', '/.well-known/oauth-authorization-server', [], [], ['HTTP_HOST' => 'www.example.com', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_X_FORWARDED_HOST' => 'attacker.example']);

    self::assertResponseStatusCodeSame(404);
    self::assertStringNotContainsString('attacker.example', (string) $this->client->getResponse()->getContent());
  }

  public function testWithTrustedHostsAnInjectedHostIsRefusedBySymfony(): void
  {
    $this->client->request('GET', '/.well-known/oauth-authorization-server', [], [], ['HTTP_HOST' => 'attacker.example', 'HTTPS' => 'on']);

    self::assertResponseStatusCodeSame(400);
    self::assertStringNotContainsString('https://attacker.example', (string) $this->client->getResponse()->getContent());
  }

  public function testWithoutTrustedHostsAnOAuthAccessTokenIsRefused(): void
  {
    // A token issued on the public host while framework.trusted_hosts was configured
    $this->client->setServerParameter('HTTP_HOST', 'www.example.com');
    $this->client->setServerParameter('HTTPS', 'on');
    $tokens = $this->publicTokens();
    self::assertSame(200, $this->mcp($tokens['access_token'], 'tools/list')[0]);

    Request::setTrustedHosts([]);
    [$status, , $challenge] = $this->mcp($tokens['access_token'], 'tools/list');

    self::assertSame(401, $status);
    // No URL of OAuth in the challenge: it would be computed from the host of the request
    self::assertSame('Bearer error="invalid_token"', $this->firstChallengeParameter($challenge));
  }

  /**
   * loopbackHosts
   *
   * @return iterable<string, array{string, int}>
   */
  public static function loopbackHosts(): iterable
  {
    yield 'localhost' => ['localhost', 200];
    yield '127.0.0.1' => ['127.0.0.1', 200];
    yield '::1' => ['[::1]', 200];
    yield 'a subdomain of localhost' => ['app.localhost', 404];
    yield 'another address of 127.0.0.0/8' => ['127.0.0.2', 404];
  }

  #[DataProvider('loopbackHosts')]
  public function testWithoutTrustedHostsOAuthIsAvailableOnTheLoopbackHostsOnly(string $host, int $status): void
  {
    Request::setTrustedHosts([]);

    $this->client->request('GET', '/.well-known/oauth-authorization-server', [], [], ['HTTP_HOST' => $host]);

    self::assertResponseStatusCodeSame($status);
  }

  public function testWithoutTrustedHostsTheFlowWorksOnLocalhost(): void
  {
    Request::setTrustedHosts([]);
    $clientId = $this->newClient();

    $tokens = $this->tokens($clientId);

    self::assertIsString($tokens['access_token']);
    self::assertSame(200, $this->mcp($tokens['access_token'], 'tools/list')[0]);
  }

  /**
   * publicTokens
   * The tokens of a client on https://www.example.com.
   *
   * @return array{access_token: string}
   */
  private function publicTokens(): array
  {
    $clientId = $this->newClient();
    [$code, $verifier] = $this->authorizationCode($clientId, 'root', true, ['resource' => self::PUBLIC_RESOURCE]);
    [$status, $body] = $this->tokenRequest([
      'grant_type' => 'authorization_code',
      'code' => $code,
      'redirect_uri' => self::REDIRECT_URI,
      'client_id' => $clientId,
      'code_verifier' => $verifier,
      'resource' => self::PUBLIC_RESOURCE,
    ]);
    self::assertSame(200, $status, (string) json_encode($body));
    self::assertIsString($body['access_token']);

    return ['access_token' => $body['access_token']];
  }

  /**
   * firstChallengeParameter
   *
   * @param string|null $challenge
   *
   * @return string The scheme and the parameter "error" of the challenge
   */
  private function firstChallengeParameter(?string $challenge): string
  {
    self::assertIsString($challenge);
    self::assertStringNotContainsString('resource_metadata', $challenge);

    return explode(', ', $challenge)[0];
  }
}
