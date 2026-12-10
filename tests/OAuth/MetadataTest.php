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

/**
 * Austral Metadata Test.
 *
 * The discovery documents: the protected resource metadata (RFC 9728) at the path of the MCP server and at the root,
 * and the metadata of the authorization server (RFC 8414), exactly; computed from the host of the request (one
 * issuer by domain); not found over HTTP on a host that is not a loopback host (the authorization server is served
 * over HTTPS); kept by the client only (Cache-Control: private).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class MetadataTest extends OAuthTestCase
{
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
  public function testTheProtectedResourceMetadata(string $path): void
  {
    $this->client->request('GET', $path);

    self::assertResponseIsSuccessful();
    self::assertResponseHeaderSame('Content-Type', 'application/json');
    self::assertSame([
      'resource' => 'http://localhost/mcp',
      'authorization_servers' => ['http://localhost'],
      'scopes_supported' => ['mcp:read', 'mcp:write'],
      'bearer_methods_supported' => ['header'],
    ], json_decode((string) $this->client->getResponse()->getContent(), true));
  }

  public function testTheMetadataOfTheAuthorizationServer(): void
  {
    $this->client->request('GET', '/.well-known/oauth-authorization-server');

    self::assertResponseIsSuccessful();
    self::assertSame([
      'issuer' => 'http://localhost',
      'authorization_endpoint' => 'http://localhost/austral-admin/mcp/authorize',
      'token_endpoint' => 'http://localhost/mcp/oauth/token',
      'registration_endpoint' => 'http://localhost/mcp/oauth/register',
      'revocation_endpoint' => 'http://localhost/mcp/oauth/revoke',
      'scopes_supported' => ['mcp:read', 'mcp:write', 'offline_access'],
      'response_types_supported' => ['code'],
      'response_modes_supported' => ['query'],
      'grant_types_supported' => ['authorization_code', 'refresh_token'],
      'token_endpoint_auth_methods_supported' => ['none'],
      'revocation_endpoint_auth_methods_supported' => ['none'],
      'code_challenge_methods_supported' => ['S256'],
      'authorization_response_iss_parameter_supported' => true,
    ], json_decode((string) $this->client->getResponse()->getContent(), true));
  }

  /**
   * documents
   *
   * @return iterable<string, array{string}>
   */
  public static function documents(): iterable
  {
    yield 'protected resource' => ['/.well-known/oauth-protected-resource/mcp'];
    yield 'protected resource at the root' => ['/.well-known/oauth-protected-resource'];
    yield 'authorization server' => ['/.well-known/oauth-authorization-server'];
  }

  #[DataProvider('documents')]
  public function testTheDocumentsAreKeptByTheClientOnly(string $path): void
  {
    // They depend on the host of the request: never in a shared cache
    $this->client->request('GET', 'https://www.example.com'.$path);

    self::assertResponseIsSuccessful();
    $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
    self::assertStringContainsString('private', $cacheControl);
    self::assertStringContainsString('max-age=3600', $cacheControl);
    self::assertStringNotContainsString('public', $cacheControl);
  }

  public function testTheUrlsAreTheUrlsOfTheHostOfTheRequest(): void
  {
    $this->client->request('GET', 'https://www.example.com/.well-known/oauth-authorization-server');
    $server = json_decode((string) $this->client->getResponse()->getContent(), true);
    $this->client->request('GET', 'https://www.example.com/.well-known/oauth-protected-resource/mcp');
    $resource = json_decode((string) $this->client->getResponse()->getContent(), true);

    self::assertIsArray($server);
    self::assertIsArray($resource);
    self::assertSame('https://www.example.com', $server['issuer']);
    self::assertSame('https://www.example.com/mcp/oauth/token', $server['token_endpoint']);
    self::assertSame('https://www.example.com/mcp', $resource['resource']);
    self::assertSame(['https://www.example.com'], $resource['authorization_servers']);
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
  }

  #[DataProvider('endpoints')]
  public function testOAuthIsNotServedOverHttpOnAPublicHost(string $method, string $path): void
  {
    $this->client->request($method, 'http://www.example.com'.$path);

    self::assertResponseStatusCodeSame(404);
  }

  #[DataProvider('endpoints')]
  public function testTheEndpointsArePublic(string $method, string $path): void
  {
    // No firewall: no redirection to a login, no challenge; the answer of the endpoint itself (JSON)
    $this->client->request($method, 'https://www.example.com'.$path);

    $response = $this->client->getResponse();
    self::assertNotContains($response->getStatusCode(), [302, 403, 404]);
    self::assertFalse($response->headers->has('WWW-Authenticate'));
    self::assertSame('application/json', $response->headers->get('Content-Type'));
  }
}
