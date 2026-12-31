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

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\McpBundle\OAuth\AuthorizationService;
use Austral\McpBundle\OAuth\ClientRegistrar;
use Austral\McpBundle\OAuth\TokenService;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral OAuth Disabled Test.
 *
 * austral_mcp.oauth.enabled: false (the default): the endpoints of OAuth are not found, the 401 of the MCP server is
 * a plain "Bearer" challenge, the OAuth tokens are refused, "my account" has no block "Connected applications" and
 * the module of the applications is disabled; the personal access tokens work alone.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthDisabledTest extends McpTestCase
{
  /**
   * endpoints
   *
   * @return iterable<string, array{string, string}>
   */
  public static function endpoints(): iterable
  {
    yield 'protected resource' => ['GET', '/.well-known/oauth-protected-resource/mcp'];
    yield 'authorization server' => ['GET', '/.well-known/oauth-authorization-server'];
    yield 'registration' => ['POST', '/mcp/oauth/register'];
    yield 'token' => ['POST', '/mcp/oauth/token'];
    yield 'revocation' => ['POST', '/mcp/oauth/revoke'];
    yield 'authorization' => ['GET', '/austral-admin/mcp/authorize'];
    yield 'revocation of an application' => ['POST', '/austral-admin/me/mcp-applications/x/revoke'];
  }

  #[DataProvider('endpoints')]
  public function testTheEndpointsAreNotFound(string $method, string $path): void
  {
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request($method, $path);

    self::assertResponseStatusCodeSame(404);
  }

  public function testThe401IsAPlainChallenge(): void
  {
    $this->client->request('POST', '/mcp', [], [], ['CONTENT_TYPE' => 'application/json'], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

    self::assertResponseStatusCodeSame(401);
    self::assertSame('Bearer', $this->client->getResponse()->headers->get('WWW-Authenticate'));
    self::assertStringContainsString('send a valid personal access token', (string) $this->client->getResponse()->getContent());
  }

  public function testAnOAuthTokenIsRefused(): void
  {
    // A token issued while OAuth was enabled
    $requestStack = $this->service(RequestStack::class);
    $requestStack->push(Request::create('http://localhost/mcp'));
    $client = $this->service(ClientRegistrar::class)->register(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']]);
    $verifier = str_repeat('v', 43);
    $authorizationRequest = $this->service(AuthorizationService::class)->validate([
      'response_type' => 'code',
      'client_id' => $client->getClientId(),
      'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
      'code_challenge_method' => 'S256',
    ]);
    $tokens = $this->service(TokenService::class);
    $code = $tokens->approve($authorizationRequest, $this->findUser('root'), ['mcp:read', 'mcp:write']);
    $issued = $tokens->token(['grant_type' => 'authorization_code', 'client_id' => $client->getClientId(), 'code' => $code, 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'code_verifier' => $verifier]);
    $requestStack->pop();
    self::assertIsString($issued['access_token']);

    $this->client->request('POST', '/mcp', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$issued['access_token']], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

    self::assertResponseStatusCodeSame(401);
  }

  public function testAPersonalTokenWorks(): void
  {
    [$token] = $this->accessToken('root');

    $this->client->request('POST', '/mcp', [], [], [
      'CONTENT_TYPE' => 'application/json',
      'HTTP_ACCEPT' => 'application/json, text/event-stream',
      'HTTP_AUTHORIZATION' => "Bearer {$token}",
    ], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

    self::assertResponseIsSuccessful();
  }

  public function testMyAccountHasNoApplications(): void
  {
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $crawler = $this->client->request('GET', '/austral-admin/me');

    self::assertResponseIsSuccessful();
    self::assertCount(1, $crawler->filterXPath("//section[contains(@class, 'austral-mcp-tokens')]"));
    self::assertCount(0, $crawler->filterXPath("//section[contains(@class, 'austral-mcp-applications')]"));
    // Nor the URL of the MCP server and the steps to connect an AI with OAuth
    self::assertCount(0, $crawler->filterXPath("//*[@id='austral-mcp-server-url']"));
    self::assertStringNotContainsString('Connect an AI', (string) $this->client->getResponse()->getContent());
  }

  public function testTheModuleOfTheApplicationsIsDisabled(): void
  {
    $registry = $this->service(ModuleRegistry::class);

    self::assertFalse($registry->has('mcp/applications'));
    self::assertTrue($registry->has('mcp/tokens'));
  }
}
