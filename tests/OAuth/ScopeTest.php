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

use Austral\McpBundle\Module\McpModuleRegistry;
use Austral\McpBundle\Module\ModuleToolFactory;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use Austral\McpBundle\Tests\Fixtures\Tool\StatsTool;
use Austral\McpBundle\Tool\McpReadOnlyToolInterface;
use Austral\McpBundle\Tool\ToolRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Scope Test.
 *
 * The scopes of an OAuth token restrict the tools, on top of the rights of the user: mcp:read gives the tools that
 * read (list, get, the tools implementing McpReadOnlyToolInterface); mcp:write every tool. A tool that needs
 * mcp:write is not listed for a token with mcp:read only, and its call is refused with a 403 insufficient_scope that
 * gives the scope needed (step-up authorization). A personal token has every scope.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ScopeTest extends OAuthTestCase
{
  public function testAReadOnlyTokenListsTheToolsThatRead(): void
  {
    $tokens = $this->tokens($this->newClient(), 'root', false);
    self::assertIsString($tokens['access_token']);

    self::assertSame(['news_list', 'news_get', 'news-reader_list', 'news-reader_get'], $this->toolNames($tokens['access_token']));
  }

  public function testAWriteTokenListsEveryTool(): void
  {
    $tokens = $this->tokens($this->newClient(), 'root');
    self::assertIsString($tokens['access_token']);

    self::assertSame(['news_list', 'news_get', 'news_update', 'news_publish', 'news-reader_list', 'news-reader_get', 'site_stats'], $this->toolNames($tokens['access_token']));
  }

  /**
   * writingTools
   *
   * @return iterable<string, array{string, array<string, mixed>}>
   */
  public static function writingTools(): iterable
  {
    yield 'update' => ['news_update', ['id' => '__news__', 'fields' => ['title' => 'Changed']]];
    yield 'extra action' => ['news_publish', ['id' => '__news__']];
    yield 'tool without module' => ['site_stats', []];
  }

  /**
   * @param array<string, mixed> $arguments
   */
  #[DataProvider('writingTools')]
  public function testAReadOnlyTokenCannotChange(string $tool, array $arguments): void
  {
    $news = $this->news(['title' => 'Hello']);
    $tokens = $this->tokens($this->newClient(), 'root', false);
    self::assertIsString($tokens['access_token']);
    $arguments = array_map(static fn (mixed $value): mixed => '__news__' === $value ? $news->getId() : $value, $arguments);

    [$status, $body, $challenge] = $this->mcp($tokens['access_token'], 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);

    self::assertSame(403, $status);
    self::assertSame('Bearer error="insufficient_scope", error_description="The token of the application does not allow this tool.", resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp", scope="mcp:write"', $challenge);
    self::assertSame(1, $body['id'] ?? null);
    self::assertStringContainsString('mcp:write', (string) ($body['error']['message'] ?? ''));
    self::assertSame('Hello', $this->reload($news)->getTitle());
  }

  public function testAReadOnlyTokenReads(): void
  {
    $news = $this->news(['title' => 'Hello']);
    $tokens = $this->tokens($this->newClient(), 'root', false);
    self::assertIsString($tokens['access_token']);

    [$status, $body] = $this->mcp($tokens['access_token'], 'tools/call', ['name' => 'news_get', 'arguments' => ['id' => $news->getId()]]);

    self::assertSame(200, $status);
    self::assertFalse($body['result']['isError'] ?? false);
    self::assertStringContainsString('Hello', (string) json_encode($body['result']));
  }

  public function testAWriteTokenChanges(): void
  {
    $news = $this->news(['title' => 'Hello']);
    $tokens = $this->tokens($this->newClient(), 'root');
    self::assertIsString($tokens['access_token']);

    [$status, $body] = $this->mcp($tokens['access_token'], 'tools/call', ['name' => 'news_update', 'arguments' => ['id' => $news->getId(), 'fields' => ['title' => 'Changed']]]);

    self::assertSame(200, $status);
    self::assertFalse($body['result']['isError'] ?? false);
    self::assertSame('Changed', $this->reload($news)->getTitle());
  }

  public function testTheScopesNeverGiveMoreThanTheRightsOfTheUser(): void
  {
    // "editor" may only list the news: a write token does not give him the update
    $tokens = $this->tokens($this->newClient(), 'editor');
    self::assertIsString($tokens['access_token']);
    $news = $this->news();

    [$status, $body] = $this->mcp($tokens['access_token'], 'tools/call', ['name' => 'news_update', 'arguments' => ['id' => $news->getId(), 'fields' => ['title' => 'Changed']]]);

    self::assertSame(200, $status);
    self::assertSame('The tool "news_update" does not exist or you are not allowed to use it.', $body['error']['message'] ?? null);
  }

  public function testTheScopeOfEachTool(): void
  {
    $readOnly = new class implements McpReadOnlyToolInterface {
      /**
       * {@inheritDoc}
       */
      public function getName(): string
      {
        return 'read_stats';
      }

      /**
       * {@inheritDoc}
       */
      public function getDescription(): string
      {
        return 'Reads the statistics.';
      }

      /**
       * {@inheritDoc}
       */
      public function getInputSchema(): array
      {
        return ['type' => 'object'];
      }

      /**
       * {@inheritDoc}
       */
      public function getRequiredRole(): string
      {
        return 'ROLE_ADMIN_ACCESS';
      }

      /**
       * {@inheritDoc}
       *
       * @return array<string, mixed>
       */
      public function execute(array $arguments): array
      {
        return ['visits' => 1];
      }
    };
    $this->login('root');
    $registry = new ToolRegistry(
      $this->service(McpModuleRegistry::class),
      $this->service(ModuleToolFactory::class),
      [$readOnly, new StatsTool('write_stats')],
      $this->service(AuthorizationCheckerInterface::class),
      $this->service(RequestStack::class),
    );

    self::assertSame(Scope::READ, $registry->requiredScope('news_list'));
    self::assertSame(Scope::READ, $registry->requiredScope('news_get'));
    self::assertSame(Scope::WRITE, $registry->requiredScope('news_update'));
    self::assertSame(Scope::WRITE, $registry->requiredScope('news_publish'));
    self::assertSame(Scope::READ, $registry->requiredScope('read_stats'));
    self::assertSame(Scope::WRITE, $registry->requiredScope('write_stats'));
    self::assertNull($registry->requiredScope('unknown'));

    // A request with mcp:read only
    $this->service(RequestStack::class)->getMainRequest()?->attributes->set(Scope::ATTRIBUTE, [Scope::READ]);
    $registry->reset();
    self::assertNotNull($registry->get('read_stats'));
    self::assertNull($registry->get('write_stats'));
    self::assertSame(['news_list', 'news_get', 'news-reader_list', 'news-reader_get', 'read_stats'], array_keys($registry->all()));
  }

  public function testTheScopes(): void
  {
    self::assertTrue(Scope::grants([Scope::WRITE], Scope::READ));
    self::assertTrue(Scope::grants([Scope::READ], Scope::READ));
    self::assertFalse(Scope::grants([Scope::READ], Scope::WRITE));
    self::assertFalse(Scope::grants([], Scope::READ));
    self::assertSame(['mcp:read', 'mcp:write', 'x'], Scope::parse('mcp:read  mcp:write mcp:read x'));
    self::assertSame([Scope::READ, Scope::WRITE], Scope::resourceScopes([Scope::WRITE, Scope::OFFLINE_ACCESS, Scope::READ]));
  }
}
