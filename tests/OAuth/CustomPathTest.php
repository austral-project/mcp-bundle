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

use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthAuthorization;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\RouterInterface;

/**
 * Austral Custom Path Test.
 *
 * The MCP server on another path (austral_mcp.path: /ai/mcp), with the firewalls of the recipe
 * (%austral_mcp.path%): the server, its challenge, the protected resource metadata, the endpoints of OAuth, the
 * audience of the tokens and "my account" use the configured path, and nothing is left on /mcp.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CustomPathTest extends OAuthTestCase
{
  private const string PATH = '/ai/mcp';

  /**
   * configuredMcpPath
   * The path of the MCP server of this test application.
   *
   * @return string
   */
  protected static function configuredMcpPath(): string
  {
    return self::PATH;
  }

  public function testThePathIsAParameterAndThePathOfTheRoutes(): void
  {
    self::assertSame(self::PATH, static::getContainer()->getParameter('austral_mcp.path'));
    $router = static::getContainer()->get('router');
    self::assertInstanceOf(RouterInterface::class, $router);
    $routes = $router->getRouteCollection();
    self::assertSame('/ai/mcp', $routes->get('austral_mcp')?->getPath());
    self::assertSame('/.well-known/oauth-protected-resource/ai/mcp', $routes->get('austral_mcp_oauth_protected_resource')?->getPath());
    self::assertSame('/ai/mcp/oauth/register', $routes->get('austral_mcp_oauth_register')?->getPath());
    self::assertSame('/ai/mcp/oauth/token', $routes->get('austral_mcp_oauth_token')?->getPath());
    self::assertSame('/ai/mcp/oauth/revoke', $routes->get('austral_mcp_oauth_revoke')?->getPath());
    // The consent stays a page of the admin
    self::assertSame('/austral-admin/mcp/authorize', $routes->get('austral_mcp_oauth_authorize')?->getPath());
  }

  public function testTheServerIsOnTheConfiguredPath(): void
  {
    [$token] = $this->accessToken('root');

    [$status, $body] = $this->mcp($token, 'tools/list');

    self::assertSame(200, $status);
    self::assertArrayHasKey('result', $body);
  }

  /**
   * oldPaths
   *
   * @return iterable<string, array{string, string}>
   */
  public static function oldPaths(): iterable
  {
    yield 'server' => ['POST', '/mcp'];
    yield 'protected resource' => ['GET', '/.well-known/oauth-protected-resource/mcp'];
    yield 'registration' => ['POST', '/mcp/oauth/register'];
    yield 'token' => ['POST', '/mcp/oauth/token'];
    yield 'revocation' => ['POST', '/mcp/oauth/revoke'];
  }

  #[DataProvider('oldPaths')]
  public function testNothingIsLeftOnTheDefaultPath(string $method, string $path): void
  {
    [$token] = $this->accessToken('root');

    $this->client->request($method, $path, [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$token}"], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

    self::assertResponseStatusCodeSame(404);
  }

  public function testThe401GivesTheProtectedResourceMetadataOfThePath(): void
  {
    [$status, , $challenge] = $this->mcp(null, 'tools/list');

    self::assertSame(401, $status);
    self::assertSame('Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/ai/mcp", scope="mcp:read mcp:write"', $challenge);
  }

  /**
   * protectedResourcePaths
   *
   * @return iterable<string, array{string}>
   */
  public static function protectedResourcePaths(): iterable
  {
    yield 'path of the MCP server' => ['/.well-known/oauth-protected-resource/ai/mcp'];
    yield 'root' => ['/.well-known/oauth-protected-resource'];
  }

  #[DataProvider('protectedResourcePaths')]
  public function testTheProtectedResourceIsTheUrlOfThePath(string $path): void
  {
    $this->client->request('GET', $path);

    self::assertResponseIsSuccessful();
    $resource = json_decode((string) $this->client->getResponse()->getContent(), true);
    self::assertIsArray($resource);
    self::assertSame('http://localhost/ai/mcp', $resource['resource']);
    self::assertSame(['http://localhost'], $resource['authorization_servers']);
  }

  public function testTheEndpointsOfTheAuthorizationServerAreUnderThePath(): void
  {
    $this->client->request('GET', '/.well-known/oauth-authorization-server');

    self::assertResponseIsSuccessful();
    $server = json_decode((string) $this->client->getResponse()->getContent(), true);
    self::assertIsArray($server);
    self::assertSame('http://localhost', $server['issuer']);
    self::assertSame('http://localhost/austral-admin/mcp/authorize', $server['authorization_endpoint']);
    self::assertSame('http://localhost/ai/mcp/oauth/token', $server['token_endpoint']);
    self::assertSame('http://localhost/ai/mcp/oauth/register', $server['registration_endpoint']);
    self::assertSame('http://localhost/ai/mcp/oauth/revoke', $server['revocation_endpoint']);
  }

  public function testTheWholeFlowOnThePath(): void
  {
    $this->news(['title' => 'Hello path']);
    $clientId = $this->newClient();

    $tokens = $this->tokens($clientId, 'editor');

    // The audience of the tokens is the URL of the configured path
    $authorizations = $this->authorizations();
    self::assertCount(1, $authorizations);
    self::assertSame('http://localhost/ai/mcp', $authorizations[0]->getResource());
    self::assertIsString($tokens['access_token']);
    self::assertIsString($tokens['refresh_token']);
    [$status, $initialized] = $this->mcp($tokens['access_token'], 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'Claude', 'version' => '1.0']]);
    self::assertSame(200, $status);
    self::assertArrayHasKey('result', $initialized);
    [$status, $listed] = $this->mcp($tokens['access_token'], 'tools/call', ['name' => 'news_list', 'arguments' => new \stdClass()]);
    self::assertSame(200, $status);
    self::assertStringContainsString('Hello path', (string) json_encode($listed['result'] ?? null));

    // Refresh and revocation on the endpoints of the path
    [$status, $refreshed] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId, 'resource' => 'http://localhost/ai/mcp']);
    self::assertSame(200, $status);
    self::assertIsString($refreshed['access_token']);
    self::assertSame(['news_list', 'news-reader_list', 'site_stats'], $this->toolNames($refreshed['access_token']));
    [$status] = $this->tokenRequest(['token' => $refreshed['access_token'], 'client_id' => $clientId], '/ai/mcp/oauth/revoke');
    self::assertSame(200, $status);
    [$status] = $this->mcp($refreshed['access_token'], 'tools/list');
    self::assertSame(401, $status);
  }

  public function testTheDefaultPathIsNotTheResource(): void
  {
    [, $challenge] = self::pkce();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($this->newClient(), $challenge, ['resource' => 'http://localhost/mcp'])));

    self::assertResponseStatusCodeSame(303);
    $query = self::query((string) $this->client->getResponse()->headers->get('Location'));
    self::assertSame('invalid_target', $query['error'] ?? null);
  }

  public function testATokenOfTheDefaultPathIsRefused(): void
  {
    // An authorization given for /mcp (before a change of the path): its tokens are not for this MCP server
    $tokens = $this->tokens($this->newClient(), 'root');
    self::assertIsString($tokens['access_token']);
    $this->doctrine()->createQuery('UPDATE '.McpOAuthAuthorization::class.' a SET a.resource = :resource')
      ->setParameter('resource', 'http://localhost/mcp')
      ->execute();
    $this->doctrine()->clear();

    [$status, , $challenge] = $this->mcp($tokens['access_token'], 'tools/list');

    self::assertSame(401, $status);
    self::assertSame('Bearer error="invalid_token", resource_metadata="http://localhost/.well-known/oauth-protected-resource/ai/mcp", scope="mcp:read mcp:write"', $challenge);
  }

  public function testMyAccountGivesTheUrlOfThePath(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');
    $crawler = $this->client->request('GET', '/austral-admin/me');
    $csrf = (string) $crawler->filterXPath("//meta[@name='austral-admin-csrf-token']")->attr('content');

    $crawler = $this->client->request('POST', '/austral-admin/me/mcp-tokens', ['_token' => $csrf, 'name' => 'Claude Code', 'days' => '30']);

    self::assertResponseStatusCodeSame(200);
    self::assertSame(1, preg_match('/austral_mcp_[0-9a-f]{64}/', (string) $this->client->getResponse()->getContent(), $match));
    self::assertStringContainsString('claude mcp add --transport http localhost http://localhost/ai/mcp --header "Authorization: Bearer '.$match[0].'"', $crawler->filterXPath("//pre[contains(concat(' ', normalize-space(@class), ' '), ' austral-mcp-token-command ')]")->text());
    self::assertStringContainsString('http://localhost/ai/mcp', $crawler->filterXPath('//body')->text());
  }
}
