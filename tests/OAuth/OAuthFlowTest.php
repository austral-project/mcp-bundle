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

/**
 * Austral OAuth Flow Test.
 *
 * The whole flow of a connector of an AI, as Claude runs it: the MCP server answers 401 with the URL of its
 * protected resource metadata, which gives the authorization server, whose metadata give the endpoints; the client
 * registers itself (DCR), the user logs in the admin and gives his consent, the client gets its tokens with the code
 * and the PKCE verifier, lists and calls the tools of the user, then refreshes its tokens (rotation).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthFlowTest extends OAuthTestCase
{
  public function testTheWholeFlowOfAConnector(): void
  {
    $news = $this->news(['title' => 'Hello OAuth']);

    // 1. The MCP server asks for an authorization
    [$status, , $challenge] = $this->mcp(null, 'tools/list');
    self::assertSame(401, $status);
    self::assertSame('Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp", scope="mcp:read mcp:write"', $challenge);

    // 2. Discovery: the protected resource, then the authorization server
    $this->client->request('GET', '/.well-known/oauth-protected-resource/mcp');
    $resource = json_decode((string) $this->client->getResponse()->getContent(), true);
    self::assertIsArray($resource);
    self::assertSame(self::RESOURCE, $resource['resource']);
    self::assertIsArray($resource['authorization_servers']);
    $issuer = $resource['authorization_servers'][0];
    self::assertSame(self::ISSUER, $issuer);
    $this->client->request('GET', '/.well-known/oauth-authorization-server');
    $server = json_decode((string) $this->client->getResponse()->getContent(), true);
    self::assertIsArray($server);
    self::assertSame($issuer, $server['issuer']);

    // 3. Registration
    [$status, $registered] = $this->register([
      'client_name' => 'Claude',
      'redirect_uris' => [self::REDIRECT_URI],
      'grant_types' => ['authorization_code', 'refresh_token'],
      'response_types' => ['code'],
      'token_endpoint_auth_method' => 'none',
    ]);
    self::assertSame(201, $status);
    self::assertIsString($registered['client_id']);
    $clientId = $registered['client_id'];

    // 4. Authorization: the user is not logged in, logs in and comes back to the consent
    [$verifier, $codeChallenge] = self::pkce();
    $parameters = self::authorizeParameters($clientId, $codeChallenge);
    self::assertIsString($server['authorization_endpoint']);
    $authorizeUrl = $server['authorization_endpoint'].'?'.http_build_query($parameters);
    $this->client->request('GET', $authorizeUrl);
    self::assertResponseRedirects();
    self::assertStringEndsWith('/austral-admin/login', (string) $this->client->getResponse()->headers->get('Location'));
    $this->client->request('POST', '/austral-admin/login', ['_username' => 'editor', '_password' => 'secret']);
    // Back to the authorization request (the same parameters, normalized by the target path of the firewall)
    $target = (string) $this->client->getResponse()->headers->get('Location');
    self::assertStringStartsWith('http://localhost/austral-admin/mcp/authorize?', $target);
    self::assertEquals($parameters, self::query($target));
    $location = $this->consent($parameters);
    self::assertStringStartsWith(self::REDIRECT_URI.'?', $location);
    $query = self::query($location);
    self::assertSame('the-state-of-the-client', $query['state']);
    self::assertSame($issuer, $query['iss']);
    self::assertIsString($query['code']);

    // 5. Token
    self::assertIsString($server['token_endpoint']);
    [$status, $tokens] = $this->tokenRequest([
      'grant_type' => 'authorization_code',
      'code' => $query['code'],
      'redirect_uri' => self::REDIRECT_URI,
      'client_id' => $clientId,
      'code_verifier' => $verifier,
      'resource' => self::RESOURCE,
    ], $server['token_endpoint']);
    self::assertSame(200, $status);
    self::assertSame('Bearer', $tokens['token_type']);
    self::assertSame(3600, $tokens['expires_in']);
    self::assertSame('mcp:read mcp:write', $tokens['scope']);
    self::assertIsString($tokens['access_token']);
    self::assertIsString($tokens['refresh_token']);

    // 6. The tools of the user ("editor" may only list the news, and use the tool of the application)
    [$status, $initialized] = $this->mcp($tokens['access_token'], 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 'Claude', 'version' => '1.0']]);
    self::assertSame(200, $status);
    self::assertArrayHasKey('result', $initialized);
    self::assertSame(['news_list', 'news-reader_list', 'site_stats'], $this->toolNames($tokens['access_token']));
    [$status, $listed] = $this->mcp($tokens['access_token'], 'tools/call', ['name' => 'news_list', 'arguments' => new \stdClass()]);
    self::assertSame(200, $status);
    self::assertStringContainsString('Hello OAuth', (string) json_encode($listed['result'] ?? null));
    self::assertStringContainsString($news->getId(), (string) json_encode($listed['result'] ?? null));

    // 7. Refresh: new tokens, the new access token works
    [$status, $refreshed] = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $clientId, 'resource' => self::RESOURCE]);
    self::assertSame(200, $status);
    self::assertIsString($refreshed['access_token']);
    self::assertIsString($refreshed['refresh_token']);
    self::assertNotSame($tokens['refresh_token'], $refreshed['refresh_token']);
    self::assertSame(['news_list', 'news-reader_list', 'site_stats'], $this->toolNames($refreshed['access_token']));
  }
}
