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
use Symfony\Component\Routing\RouterInterface;

/**
 * Austral Host Test.
 *
 * The MCP server on its own host (austral_mcp.host: mcp.example.com) and the admin on another one
 * (austral_admin.host: admin.example.com, at the root of its host), with the firewalls and the access rules of the
 * recipes (host: '%austral_mcp.host%', '%austral_admin.host%'): the server, the endpoints of OAuth and the documents
 * of discovery only answer on the host of the MCP server, the pages of the admin of the bundle (my account, consent)
 * only on the host of the admin; the issuer and the resource are on the host of the MCP server, the authorization
 * endpoint on the host of the admin.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class HostTest extends OAuthTestCase
{
  private const string MCP = 'https://mcp.example.com';

  private const string ADMIN = 'https://admin.example.com';

  /**
   * mcpConfig
   * The host of the MCP server.
   *
   * @return array<string, mixed>
   */
  protected static function mcpConfig(): array
  {
    return ['host' => 'mcp.example.com'];
  }

  /**
   * adminConfig
   * The admin on its own host, at its root.
   *
   * @return array<string, mixed>
   */
  protected static function adminConfig(): array
  {
    return ['host' => 'admin.example.com', 'path' => '/'];
  }

  /**
   * mcpPath
   * Absolute: the requests of the helpers go to the host of the MCP server.
   *
   * @return string
   */
  protected static function mcpPath(): string
  {
    return self::MCP.'/mcp';
  }

  /**
   * resource
   * The MCP server on its host.
   *
   * @return string
   */
  protected static function resource(): string
  {
    return self::MCP.'/mcp';
  }

  /**
   * authorizeUrl
   * The consent on the host of the admin.
   *
   * @return string
   */
  protected static function authorizeUrl(): string
  {
    return self::ADMIN.'/mcp/authorize';
  }

  public function testTheHostsAreParametersAndTheHostsOfTheRoutes(): void
  {
    self::assertSame('mcp.example.com', static::getContainer()->getParameter('austral_mcp.host'));
    self::assertSame('admin.example.com', static::getContainer()->getParameter('austral_admin.host'));
    $router = static::getContainer()->get('router');
    self::assertInstanceOf(RouterInterface::class, $router);
    $routes = $router->getRouteCollection();
    foreach (['austral_mcp', 'austral_mcp_oauth_protected_resource', 'austral_mcp_oauth_protected_resource_root', 'austral_mcp_oauth_authorization_server', 'austral_mcp_oauth_register', 'austral_mcp_oauth_token', 'austral_mcp_oauth_revoke'] as $name)
    {
      self::assertSame('mcp.example.com', $routes->get($name)?->getHost(), $name);
    }
    foreach (['austral_mcp_admin_token_create', 'austral_mcp_admin_token_revoke', 'austral_mcp_admin_token_delete', 'austral_mcp_oauth_authorize', 'austral_mcp_admin_application_revoke'] as $name)
    {
      self::assertSame('admin.example.com', $routes->get($name)?->getHost(), $name);
    }
    self::assertSame('/mcp/authorize', $routes->get('austral_mcp_oauth_authorize')?->getPath());
    self::assertSame('/me/mcp-tokens', $routes->get('austral_mcp_admin_token_create')?->getPath());
  }

  public function testTheServerAnswersOnItsHost(): void
  {
    [$token] = $this->accessToken('root');

    [$status, $body] = $this->mcp($token, 'tools/list');

    self::assertSame(200, $status);
    self::assertArrayHasKey('result', $body);
  }

  /**
   * otherHosts
   *
   * @return iterable<string, array{string}>
   */
  public static function otherHosts(): iterable
  {
    yield 'website' => ['https://www.example.com'];
    yield 'domain' => ['https://example.com'];
    yield 'localhost' => ['http://localhost'];
  }

  #[DataProvider('otherHosts')]
  public function testTheServerIsNotOnAnotherHost(string $origin): void
  {
    [$token] = $this->accessToken('root');

    $this->client->request('POST', $origin.'/mcp', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_AUTHORIZATION' => "Bearer {$token}"], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

    self::assertResponseStatusCodeSame(404);
  }

  public function testTheServerIsNotInTheAdmin(): void
  {
    // The firewall of the admin covers its whole host; there, /mcp is the module "MCP" of the admin (the tokens and
    // the applications, GET only): no MCP server
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request('POST', self::ADMIN.'/mcp', [], [], ['CONTENT_TYPE' => 'application/json'], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

    self::assertResponseStatusCodeSame(405);
    self::assertStringNotContainsString('jsonrpc', (string) $this->client->getResponse()->getContent());
  }

  /**
   * endpointsOnOtherHosts
   *
   * @return iterable<string, array{string, string}>
   */
  public static function endpointsOnOtherHosts(): iterable
  {
    foreach (['website' => 'https://www.example.com', 'admin' => self::ADMIN] as $host => $origin)
    {
      yield "protected resource, {$host}" => ['GET', $origin.'/.well-known/oauth-protected-resource/mcp'];
      yield "protected resource at the root, {$host}" => ['GET', $origin.'/.well-known/oauth-protected-resource'];
      yield "authorization server, {$host}" => ['GET', $origin.'/.well-known/oauth-authorization-server'];
      yield "registration, {$host}" => ['POST', $origin.'/mcp/oauth/register'];
      yield "token, {$host}" => ['POST', $origin.'/mcp/oauth/token'];
      yield "revocation, {$host}" => ['POST', $origin.'/mcp/oauth/revoke'];
    }
  }

  #[DataProvider('endpointsOnOtherHosts')]
  public function testTheEndpointsOfOAuthAreNotOnAnotherHost(string $method, string $url): void
  {
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request($method, $url, [], [], ['CONTENT_TYPE' => 'application/json'], '{}');

    self::assertResponseStatusCodeSame(404);
  }

  /**
   * protectedResourcePaths
   *
   * @return iterable<string, array{string}>
   */
  public static function protectedResourcePaths(): iterable
  {
    yield 'path of the MCP server' => ['/.well-known/oauth-protected-resource/mcp'];
    yield 'root' => ['/.well-known/oauth-protected-resource'];
  }

  #[DataProvider('protectedResourcePaths')]
  public function testTheProtectedResourceIsOnTheHostOfTheServer(string $path): void
  {
    $this->client->request('GET', self::MCP.$path);

    self::assertResponseIsSuccessful();
    $resource = json_decode((string) $this->client->getResponse()->getContent(), true);
    self::assertIsArray($resource);
    self::assertSame(self::MCP.'/mcp', $resource['resource']);
    self::assertSame([self::MCP], $resource['authorization_servers']);
  }

  public function testTheAuthorizationEndpointIsOnTheHostOfTheAdmin(): void
  {
    $this->client->request('GET', self::MCP.'/.well-known/oauth-authorization-server');

    self::assertResponseIsSuccessful();
    $server = json_decode((string) $this->client->getResponse()->getContent(), true);
    self::assertIsArray($server);
    self::assertSame(self::MCP, $server['issuer']);
    self::assertSame(self::ADMIN.'/mcp/authorize', $server['authorization_endpoint']);
    self::assertSame(self::MCP.'/mcp/oauth/token', $server['token_endpoint']);
    self::assertSame(self::MCP.'/mcp/oauth/register', $server['registration_endpoint']);
    self::assertSame(self::MCP.'/mcp/oauth/revoke', $server['revocation_endpoint']);
  }

  public function testThe401GivesTheProtectedResourceMetadataOfTheHost(): void
  {
    [$status, , $challenge] = $this->mcp(null, 'tools/list');

    self::assertSame(401, $status);
    self::assertSame('Bearer resource_metadata="https://mcp.example.com/.well-known/oauth-protected-resource/mcp", scope="mcp:read mcp:write"', $challenge);
  }

  public function testTheWholeFlowOnTheTwoHosts(): void
  {
    $this->news(['title' => 'Hello host']);
    // Registration on the host of the MCP server
    $clientId = $this->newClient();
    [$verifier, $challenge] = self::pkce();
    $authorize = self::authorizeUrl().'?'.http_build_query(self::authorizeParameters($clientId, $challenge));

    // Authorization on the host of the admin: its login first, then back to the consent
    $this->client->request('GET', $authorize);
    self::assertResponseRedirects();
    self::assertSame(self::ADMIN.'/login', $this->absolute((string) $this->client->getResponse()->headers->get('Location')));
    $crawler = $this->client->request('GET', self::ADMIN.'/login');
    self::assertResponseIsSuccessful();
    $this->client->submit($crawler->filterXPath("//form[contains(@class, 'austral-security-form')]")->form(['_username' => 'editor', '_password' => 'secret']));
    self::assertResponseRedirects();
    $target = $this->absolute((string) $this->client->getResponse()->headers->get('Location'));
    self::assertSame(self::authorizeUrl(), strtok($target, '?'));
    self::assertEquals(self::authorizeParameters($clientId, $challenge), self::query($target));
    $location = $this->consent(self::authorizeParameters($clientId, $challenge));
    self::assertStringStartsWith(self::REDIRECT_URI.'?', $location);
    $query = self::query($location);
    self::assertIsString($query['code'] ?? null);
    // The issuer of the response is the one of the documents of discovery (RFC 9207), not the host of the admin
    self::assertSame(self::MCP, $query['iss'] ?? null);
    self::assertSame('the-state-of-the-client', $query['state'] ?? null);

    // Token on the host of the MCP server, for the MCP server of this host
    [$status, $tokens] = $this->tokenRequest([
      'grant_type' => 'authorization_code',
      'code' => $query['code'],
      'redirect_uri' => self::REDIRECT_URI,
      'client_id' => $clientId,
      'code_verifier' => $verifier,
      'resource' => self::MCP.'/mcp',
    ]);
    self::assertSame(200, $status, (string) json_encode($tokens));
    self::assertIsString($tokens['access_token']);
    $authorizations = $this->authorizations();
    self::assertCount(1, $authorizations);
    self::assertSame(self::MCP.'/mcp', $authorizations[0]->getResource());

    self::assertSame(['news_list', 'news-reader_list', 'site_stats'], $this->toolNames($tokens['access_token']));
    [$status, $listed] = $this->mcp($tokens['access_token'], 'tools/call', ['name' => 'news_list', 'arguments' => new \stdClass()]);
    self::assertSame(200, $status);
    self::assertStringContainsString('Hello host', (string) json_encode($listed['result'] ?? null));
  }

  public function testTheResourceOfAnotherHostIsRefused(): void
  {
    [, $challenge] = self::pkce();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request('GET', self::authorizeUrl().'?'.http_build_query(self::authorizeParameters($this->newClient(), $challenge, ['resource' => self::ADMIN.'/mcp'])));

    self::assertResponseStatusCodeSame(303);
    $query = self::query((string) $this->client->getResponse()->headers->get('Location'));
    self::assertSame('invalid_target', $query['error'] ?? null);
    self::assertSame(self::MCP, $query['iss'] ?? null);
  }

  /**
   * adminPagesOnOtherHosts
   *
   * @return iterable<string, array{string, string}>
   */
  public static function adminPagesOnOtherHosts(): iterable
  {
    foreach (['MCP server' => self::MCP, 'website' => 'https://www.example.com'] as $host => $origin)
    {
      yield "consent, {$host}" => ['GET', $origin.'/mcp/authorize'];
      yield "token creation, {$host}" => ['POST', $origin.'/me/mcp-tokens'];
      yield "token revocation, {$host}" => ['POST', $origin.'/me/mcp-tokens/1/revoke'];
      yield "application revocation, {$host}" => ['POST', $origin.'/me/mcp-applications/1/revoke'];
    }
  }

  #[DataProvider('adminPagesOnOtherHosts')]
  public function testThePagesOfTheAdminAreOnlyOnTheHostOfTheAdmin(string $method, string $url): void
  {
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request($method, $url);

    self::assertResponseStatusCodeSame(404);
  }

  public function testMyAccountGivesTheUrlOfTheHostOfTheServer(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');
    $crawler = $this->client->request('GET', self::ADMIN.'/me');
    self::assertResponseIsSuccessful();
    $csrf = (string) $crawler->filterXPath("//meta[@name='austral-admin-csrf-token']")->attr('content');

    $crawler = $this->client->request('POST', self::ADMIN.'/me/mcp-tokens', ['_token' => $csrf, 'name' => 'Claude Code', 'days' => '30']);

    self::assertResponseStatusCodeSame(200);
    self::assertSame(1, preg_match('/austral_mcp_[0-9a-f]{64}/', (string) $this->client->getResponse()->getContent(), $match));
    // Named after the host of the MCP server, not the host of the admin
    self::assertStringContainsString('claude mcp add --transport http mcp-example-com https://mcp.example.com/mcp --header "Authorization: Bearer '.$match[0].'"', $crawler->filterXPath("//pre[contains(concat(' ', normalize-space(@class), ' '), ' austral-mcp-token-command ')]")->text());
    self::assertStringContainsString('https://mcp.example.com/mcp', $crawler->filterXPath('//body')->text());

    // The token works on the server of this URL
    [$status] = $this->mcp($match[0], 'tools/list');
    self::assertSame(200, $status);
  }

  public function testMyAccountGivesTheUrlOfTheServerToConnectAnAi(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $crawler = $this->client->request('GET', self::ADMIN.'/me');

    self::assertResponseIsSuccessful();
    // On the host of the MCP server (austral_mcp.host), not the host of the admin
    self::assertSame(self::MCP.'/mcp', $crawler->filterXPath("//section[contains(@class, 'austral-mcp-applications')]//input[@id='austral-mcp-server-url']")->attr('value'));
    self::assertSame(self::MCP.'/mcp', $crawler->filterXPath("//section[contains(@class, 'austral-mcp-applications')]//button[@data-clipboard]")->attr('data-clipboard-value'));
  }

  /**
   * absolute
   * A location of a redirection, absolute (on the host of the admin when relative).
   *
   * @param string $location
   *
   * @return string
   */
  private function absolute(string $location): string
  {
    return str_starts_with($location, '/') ? self::ADMIN.$location : $location;
  }
}
