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

namespace Austral\McpBundle\Tests\Controller;

use Austral\McpBundle\Controller\McpController;
use Austral\McpBundle\Sanitizer\WysiwygSanitizer;
use Austral\McpBundle\Server\McpServerFactory;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Mcp Controller Test.
 *
 * The MCP server over HTTP, as an AI calls it: behind the firewall "access_token" of the recipe (401 without a
 * valid token), "initialize", "tools/list" with the tools of the user and "tools/call" with the errors of the
 * tools and of the arguments.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpControllerTest extends McpTestCase
{
  public function testATokenIsRequired(): void
  {
    [$status] = $this->call(null, 'tools/list');

    self::assertSame(401, $status);
  }

  public function testAnUnknownTokenIsRefused(): void
  {
    [$status, $body] = $this->call('austral_mcp_'.str_repeat('a', 64), 'tools/list');

    self::assertSame(401, $status);
    self::assertStringNotContainsString('"result"', $body);
  }

  public function testAnExpiredTokenIsRefused(): void
  {
    [$token] = $this->accessToken('root', '-1 minute');

    self::assertSame(401, $this->call($token, 'tools/list')[0]);
  }

  public function testARevokedTokenIsRefused(): void
  {
    [$token] = $this->accessToken('root', '+1 day', '-1 minute');

    self::assertSame(401, $this->call($token, 'tools/list')[0]);
  }

  public function testTheUserIsTheUserOfTheToken(): void
  {
    // "impostor" (no right on the modules) has the email of "root" as username: the user provider of the firewall
    // could find "root" by its email, the user of the token is used instead
    $this->impostor();
    [$token] = $this->accessToken('root@austral.dev');
    [$status, , $response] = $this->call($token, 'tools/list');

    self::assertSame(200, $status);
    self::assertSame(['site_stats'], array_column($response['result']['tools'], 'name'));
  }

  /**
   * impostor
   * An account in conflict saved before the check of the logins (LoginConflictException): in SQL, Doctrine refuses it.
   *
   * @return void
   */
  private function impostor(): void
  {
    $impostor = $this->user('impostor', UserInterface::USER_TYPE_ADMIN);
    $this->doctrine()->getConnection()->update('austral_security_user', ['username' => 'root@austral.dev'], ['id' => $impostor->getId()]);
    $this->doctrine()->clear();
  }

  public function testTheTokenOfTheOtherUserGivesItsTools(): void
  {
    $this->impostor();
    [$token] = $this->accessToken('root');

    self::assertContains('news_update', array_column($this->call($token, 'tools/list')[2]['result']['tools'], 'name'));
  }

  /**
   * notFullyAuthenticated
   * Tokens of the security that are not an authentication of this request.
   *
   * The remembered root: the RootVoter of security-bundle grants everything to a root user, IS_AUTHENTICATED_FULLY
   * included; the controller checks the token with the trust resolver.
   *
   * @return iterable<string, array{string|null}>
   */
  public static function notFullyAuthenticated(): iterable
  {
    yield 'no user' => [null];
    yield 'remembered user' => ['editor'];
    yield 'remembered root' => ['root'];
  }

  #[DataProvider('notFullyAuthenticated')]
  public function testTheControllerRefusesAUserNotFullyAuthenticated(?string $remembered): void
  {
    // Whatever the firewall of the application: the controller is called without its authentication
    $tokenStorage = $this->service(TokenStorageInterface::class);
    $tokenStorage->setToken(null);
    if (null !== $remembered)
    {
      $tokenStorage->setToken(new RememberMeToken($this->findUser($remembered), 'austral_mcp'));
    }
    $response = $this->callController();

    self::assertSame(401, $response->getStatusCode());
    self::assertSame('Bearer', $response->headers->get('WWW-Authenticate'));
    self::assertSame('application/json', $response->headers->get('Content-Type'));
    $body = json_decode((string) $response->getContent(), true);
    self::assertIsArray($body);
    self::assertSame('2.0', $body['jsonrpc']);
    self::assertSame(-32600, $body['error']['code']);
    self::assertSame('You are not authenticated: send a valid personal access token in the header "Authorization: Bearer <token>".', $body['error']['message']);
    self::assertArrayNotHasKey('result', $body);
  }

  public function testTheControllerServesAUserAuthenticatedByAnAccessToken(): void
  {
    // The request of the MCP server, with the token set by the authenticator access_token of the firewall
    $this->login('root');
    $root = $this->findUser('root');
    $this->service(TokenStorageInterface::class)->setToken(new PostAuthenticationToken($root, 'austral_mcp', $root->getRoles()));
    $response = $this->callController();

    self::assertSame(200, $response->getStatusCode());
    // The answer of the server is streamed: read by sending it
    ob_start();
    $response->sendContent();
    $body = json_decode((string) ob_get_clean(), true);
    self::assertIsArray($body);
    self::assertArrayNotHasKey('error', $body);
    self::assertContains('news_update', array_column($body['result']['tools'], 'name'));
  }

  public function testInitialize(): void
  {
    [$token] = $this->accessToken('root');
    [$status, , $response] = $this->call($token, 'initialize', [
      'protocolVersion' => '2025-06-18',
      'capabilities' => new \stdClass(),
      'clientInfo' => ['name' => 'tests', 'version' => '1.0'],
    ]);

    self::assertSame(200, $status);
    self::assertSame(['name' => McpServerFactory::NAME, 'version' => McpServerFactory::VERSION], $response['result']['serverInfo']);
    self::assertArrayHasKey('tools', $response['result']['capabilities']);
    self::assertArrayNotHasKey('resources', $response['result']['capabilities']);
  }

  public function testTheToolsOfTheUser(): void
  {
    [$root] = $this->accessToken('root');
    [$visitor] = $this->accessToken('visitor');

    self::assertSame(
      ['news_list', 'news_get', 'news_update', 'news_publish', 'news-reader_list', 'news-reader_get', 'site_stats'],
      array_column($this->call($root, 'tools/list')[2]['result']['tools'], 'name'),
    );
    self::assertSame(['site_stats'], array_column($this->call($visitor, 'tools/list')[2]['result']['tools'], 'name'));
  }

  public function testTheLastUseOfTheTokenIsSaved(): void
  {
    [$token, $entity] = $this->accessToken('root');
    $this->call($token, 'tools/list');

    $saved = $this->doctrine()->find(McpAccessToken::class, $entity->getId());
    self::assertInstanceOf(McpAccessToken::class, $saved);
    self::assertNotNull($saved->getLastUsedAt());
  }

  public function testCallATool(): void
  {
    $news = $this->news(['title' => 'Hello']);
    [$token] = $this->accessToken('root');
    [$status, , $response] = $this->call($token, 'tools/call', ['name' => 'news_get', 'arguments' => ['id' => $news->getId()]]);

    self::assertSame(200, $status);
    self::assertFalse($response['result']['isError']);
    self::assertSame($news->getId(), $response['result']['structuredContent']['id']);
    self::assertSame('Hello', $response['result']['structuredContent']['fields']['title']);
    self::assertSame('text', $response['result']['content'][0]['type']);
  }

  public function testUpdateANewsOverHttp(): void
  {
    $news = $this->news(['title' => 'Hello']);
    [$token] = $this->accessToken('root');
    [, , $response] = $this->call($token, 'tools/call', ['name' => 'news_update', 'arguments' => ['id' => $news->getId(), 'fields' => ['views' => 7]]]);

    self::assertFalse($response['result']['isError']);
    self::assertSame(7, $this->reload($news)->getViews());
  }

  public function testATextResult(): void
  {
    [$token] = $this->accessToken('root');
    [, , $response] = $this->call($token, 'tools/call', ['name' => 'news_publish', 'arguments' => ['id' => 'abc']]);

    self::assertSame([['type' => 'text', 'text' => 'published abc']], $response['result']['content']);
    self::assertArrayNotHasKey('structuredContent', $response['result']);
  }

  public function testAToolNotGrantedIsUnknown(): void
  {
    $news = $this->news();
    [$token] = $this->accessToken('visitor');
    [, , $response] = $this->call($token, 'tools/call', ['name' => 'news_get', 'arguments' => ['id' => $news->getId()]]);

    self::assertSame(-32602, $response['error']['code']);
    self::assertSame('The tool "news_get" does not exist or you are not allowed to use it.', $response['error']['message']);
  }

  public function testTheArgumentsAreCheckedAgainstTheSchema(): void
  {
    $news = $this->news();
    [$token] = $this->accessToken('root');
    [, , $response] = $this->call($token, 'tools/call', ['name' => 'news_update', 'arguments' => ['id' => $news->getId(), 'fields' => ['secret' => 'hacked']]]);

    self::assertSame(-32602, $response['error']['code']);
    self::assertSame('The arguments of the tool "news_update" are not valid.', $response['error']['message']);
    self::assertNotEmpty($response['error']['data']['validation_errors']);
    self::assertSame('s3cret', $this->reload($news)->getSecret());
  }

  public function testAnErrorOfTheToolIsTranslated(): void
  {
    [$token] = $this->accessToken('root');
    [, , $response] = $this->call($token, 'tools/call', ['name' => 'news_get', 'arguments' => ['id' => 'unknown']]);

    self::assertTrue($response['result']['isError']);
    self::assertSame('No entity with the id "unknown", or you are not allowed to read it.', $response['result']['content'][0]['text']);
  }

  public function testTheValidationErrorsAreGivenToTheAi(): void
  {
    $news = $this->news();
    [$token] = $this->accessToken('root');
    [, , $response] = $this->call($token, 'tools/call', ['name' => 'news_update', 'arguments' => ['id' => $news->getId(), 'fields' => ['title' => str_repeat('a', 80)]]]);

    self::assertTrue($response['result']['isError']);
    self::assertSame('The values are not valid, nothing was saved. Errors by field:', $response['result']['content'][0]['text']);
    $details = json_decode($response['result']['content'][1]['text'], true);
    self::assertIsArray($details);
    self::assertArrayHasKey('title', $details['errors']);
  }

  public function testAnHtmlTooLongIsATranslatedErrorOfTheTool(): void
  {
    $news = $this->news(['title' => 'Hello', 'content' => '<p>World</p>']);
    [$token] = $this->accessToken('root');
    [$status, , $response] = $this->call($token, 'tools/call', ['name' => 'news_update', 'arguments' => ['id' => $news->getId(), 'fields' => [
      'title' => 'Changed',
      'content' => '<p>'.str_repeat('a', WysiwygSanitizer::MAX_INPUT_LENGTH).'</p>',
    ]]]);

    self::assertSame(200, $status);
    self::assertTrue($response['result']['isError']);
    self::assertSame([['type' => 'text', 'text' => 'An HTML value is longer than 65536 bytes: send a shorter text.']], $response['result']['content']);
    $saved = $this->reload($news);
    self::assertSame('Hello', $saved->getTitle());
    self::assertSame('<p>World</p>', $saved->getContent());
  }

  public function testAnUnknownTool(): void
  {
    [$token] = $this->accessToken('root');
    [, , $response] = $this->call($token, 'tools/call', ['name' => 'unknown', 'arguments' => new \stdClass()]);

    self::assertSame('The tool "unknown" does not exist or you are not allowed to use it.', $response['error']['message']);
  }

  /**
   * callController
   * "tools/list" sent to the controller directly, without the firewall.
   *
   * @return Response
   */
  private function callController(): Response
  {
    $controller = $this->service(McpController::class);
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_MCP_PROTOCOL_VERSION' => '2025-06-18'];

    return $controller(Request::create('https://example.com/mcp', 'POST', [], [], [], $server, (string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])));
  }

  /**
   * call
   * A JSON-RPC request to /mcp, as a client of MCP sends it.
   *
   * @param string|null          $token
   * @param string               $method
   * @param array<string, mixed> $params
   *
   * @return array{int, string, array<string, mixed>} Status, body and body decoded
   */
  private function call(?string $token, string $method, array $params = []): array
  {
    $server = [
      'CONTENT_TYPE' => 'application/json',
      'HTTP_ACCEPT' => 'application/json, text/event-stream',
      'HTTP_MCP_PROTOCOL_VERSION' => '2025-06-18',
    ];
    if (null !== $token)
    {
      $server['HTTP_AUTHORIZATION'] = "Bearer {$token}";
    }
    $payload = ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method] + ([] !== $params ? ['params' => $params] : []);
    $this->client->request('POST', 'https://example.com/mcp', [], [], $server, (string) json_encode($payload));
    $response = $this->client->getInternalResponse();
    // kernel.reset between two requests, as a long-running server does
    $resetter = static::getContainer()->get('services_resetter');
    self::assertInstanceOf(ResetInterface::class, $resetter);
    $resetter->reset();

    $body = $response->getContent();
    $decoded = json_decode($body, true);

    return [$response->getStatusCode(), $body, \is_array($decoded) ? $decoded : []];
  }
}
