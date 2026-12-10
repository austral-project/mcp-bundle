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

namespace Austral\McpBundle\Tests\Security;

use Austral\McpBundle\Controller\McpController;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Security\CompositeAccessTokenHandler;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthAuthorization;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthToken;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

/**
 * Austral OAuth Authentication Test.
 *
 * The firewall of the MCP server with the composite token handler: a personal access token (every scope) and an
 * OAuth access token (its scopes) are accepted; an OAuth token expired, revoked, of a revoked authorization, issued
 * for another MCP server (audience) or of an inactive user is refused, as an unknown token. The answers 401 give the
 * URL of the protected resource metadata and the scopes (WWW-Authenticate), the controller too in defense in depth.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthAuthenticationTest extends OAuthTestCase
{
  private const string CHALLENGE = 'Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp", scope="mcp:read mcp:write"';

  public function testWithoutTokenThe401GivesTheProtectedResourceMetadata(): void
  {
    [$status, $body, $challenge] = $this->mcp(null, 'tools/list');

    self::assertSame(401, $status);
    self::assertSame(self::CHALLENGE, $challenge);
    self::assertSame('application/json', $this->client->getInternalResponse()->getHeader('Content-Type'));
    self::assertSame(-32600, $body['error']['code'] ?? null);
    self::assertStringContainsString('connect the application to the site (OAuth)', (string) ($body['error']['message'] ?? ''));
  }

  public function testARefusedTokenIsAnInvalidToken(): void
  {
    [$status, , $challenge] = $this->mcp('austral_oat_'.str_repeat('0', 64), 'tools/list');

    self::assertSame(401, $status);
    self::assertSame('Bearer error="invalid_token", resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp", scope="mcp:read mcp:write"', $challenge);
  }

  public function testTheControllerGivesTheSameChallenge(): void
  {
    $this->service(TokenStorageInterface::class)->setToken(null);
    $controller = $this->service(McpController::class);

    $response = $controller(Request::create('http://localhost/mcp', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'));

    self::assertSame(401, $response->getStatusCode());
    self::assertSame(self::CHALLENGE, $response->headers->get('WWW-Authenticate'));
  }

  public function testAnOAuthAccessTokenGivesTheUserOfItsAuthorization(): void
  {
    $tokens = $this->tokens($this->newClient(), 'editor');
    self::assertIsString($tokens['access_token']);

    self::assertSame(['news_list', 'news-reader_list', 'site_stats'], $this->toolNames($tokens['access_token']));
    self::assertNotNull($this->authorizations()[0]->getLastUsedAt());
  }

  public function testAPersonalAccessTokenStillWorks(): void
  {
    [$token] = $this->accessToken('root');

    [$status] = $this->mcp($token, 'tools/list');

    self::assertSame(200, $status);
    self::assertContains('news_update', $this->toolNames($token));
  }

  /**
   * refusals
   * A change of the database that makes the OAuth access token of "editor" refused.
   *
   * @return iterable<string, array{string}>
   */
  public static function refusals(): iterable
  {
    yield 'expired' => ['UPDATE '.McpOAuthToken::class.' token SET token.expiresAt = :past'];
    yield 'revoked' => ['UPDATE '.McpOAuthToken::class.' token SET token.revokedAt = :past'];
    yield 'authorization revoked' => ['UPDATE '.McpOAuthAuthorization::class.' authorization SET authorization.revokedAt = :past'];
  }

  #[DataProvider('refusals')]
  public function testARefusedOAuthToken(string $dql): void
  {
    $tokens = $this->tokens($this->newClient(), 'editor');
    self::assertIsString($tokens['access_token']);
    self::assertSame(200, $this->mcp($tokens['access_token'], 'tools/list')[0]);
    $this->doctrine()->createQuery($dql)->setParameter('past', new \DateTimeImmutable('-1 second'))->execute();
    $this->doctrine()->clear();

    [$status, , $challenge] = $this->mcp($tokens['access_token'], 'tools/list');

    self::assertSame(401, $status);
    self::assertStringStartsWith('Bearer error="invalid_token"', (string) $challenge);
  }

  public function testATokenIssuedForAnotherMcpServerIsRefused(): void
  {
    $tokens = $this->tokens($this->newClient(), 'editor');
    self::assertIsString($tokens['access_token']);
    $this->doctrine()->createQuery('UPDATE '.McpOAuthAuthorization::class.' authorization SET authorization.resource = :resource')
      ->setParameter('resource', 'https://other.example.com/mcp')
      ->execute();
    $this->doctrine()->clear();

    self::assertSame(401, $this->mcp($tokens['access_token'], 'tools/list')[0]);
  }

  public function testATokenOfADomainIsRefusedOnAnotherDomain(): void
  {
    $tokens = $this->tokens($this->newClient(), 'editor');
    self::assertIsString($tokens['access_token']);

    $this->client->request('POST', 'https://www.example.com/mcp', [], [], [
      'CONTENT_TYPE' => 'application/json',
      'HTTP_ACCEPT' => 'application/json, text/event-stream',
      'HTTP_AUTHORIZATION' => 'Bearer '.$tokens['access_token'],
    ], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');

    self::assertResponseStatusCodeSame(401);
    self::assertSame('Bearer error="invalid_token", resource_metadata="https://www.example.com/.well-known/oauth-protected-resource/mcp", scope="mcp:read mcp:write"', $this->client->getResponse()->headers->get('WWW-Authenticate'));
  }

  public function testTheTokenOfAnInactiveUserIsRefused(): void
  {
    $tokens = $this->tokens($this->newClient(), 'editor');
    self::assertIsString($tokens['access_token']);
    $editor = $this->findUser('editor');
    $editor->setIsActive(false);
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    self::assertSame(401, $this->mcp($tokens['access_token'], 'tools/list')[0]);
  }

  public function testARefreshTokenIsNotAnAccessToken(): void
  {
    $tokens = $this->tokens($this->newClient(), 'editor');
    self::assertIsString($tokens['refresh_token']);

    self::assertSame(401, $this->mcp($tokens['refresh_token'], 'tools/list')[0]);
  }

  /**
   * unknownTokens
   *
   * @return iterable<string, array{string}>
   */
  public static function unknownTokens(): iterable
  {
    yield 'another prefix' => ['ghp_'.str_repeat('a', 40)];
    yield 'an authorization code' => ['austral_oac_'.str_repeat('0', 64)];
    yield 'a malformed OAuth token' => ['austral_oat_xyz'];
  }

  #[DataProvider('unknownTokens')]
  public function testTheCompositeHandlerRefusesTheOtherTokens(string $token): void
  {
    $this->expectException(BadCredentialsException::class);

    $this->service(CompositeAccessTokenHandler::class)->getUserBadgeFrom($token);
  }

  public function testTheScopesOfTheTokenAreTheScopesOfTheRequest(): void
  {
    $tokens = $this->tokens($this->newClient(), 'editor', false);
    self::assertIsString($tokens['access_token']);
    [$personal] = $this->accessToken('editor');
    $requestStack = $this->service(RequestStack::class);
    $handler = $this->service(CompositeAccessTokenHandler::class);

    $requestStack->push($oauthRequest = Request::create('http://localhost/mcp', 'POST'));
    $handler->getUserBadgeFrom($tokens['access_token']);
    $requestStack->pop();
    $requestStack->push($personalRequest = Request::create('http://localhost/mcp', 'POST'));
    $handler->getUserBadgeFrom($personal);
    $requestStack->pop();

    self::assertSame([Scope::READ], Scope::fromRequest($oauthRequest));
    self::assertSame(Scope::RESOURCE, Scope::fromRequest($personalRequest));
  }
}
