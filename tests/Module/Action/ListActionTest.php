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

namespace Austral\McpBundle\Tests\Module\Action;

use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\McpBundle\Module\Action\ListAction;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tool\ToolRegistry;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Austral List Action Test.
 *
 * The tool news_list: the news read as the admin reads them, page by page, by id and label, with a search in the id
 * and the text fields exposed. It needs the right "list" of the module: "editor" has it, "visitor" has not.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListActionTest extends McpTestCase
{
  public function testTheDefinitionOfTheTool(): void
  {
    $this->login('root');
    $definition = $this->tool('news_list')->getDefinition();

    self::assertSame('news_list', $definition->name);
    $schema = json_decode((string) json_encode($definition->inputSchema), true);
    self::assertIsArray($schema);
    self::assertSame(['page', 'limit', 'search'], array_keys($schema['properties']));
    self::assertFalse($schema['additionalProperties']);
    self::assertSame(ListAction::MAX_LIMIT, $schema['properties']['limit']['maximum']);
    self::assertStringEndsWith('News of the site.', (string) $definition->description);
    self::assertStringContainsString('Use news_get to read the fields of one of them.', (string) $definition->description);
    self::assertNotNull($definition->annotations);
    self::assertTrue($definition->annotations->readOnlyHint);
  }

  public function testTheNewsAreListedByIdAndLabel(): void
  {
    $news = $this->news(['title' => 'Hello']);
    $this->login('root');

    self::assertSame([
      'items' => [['id' => $news->getId(), 'label' => 'Hello']],
      'page' => 1,
      'limit' => ListAction::DEFAULT_LIMIT,
      'total' => 1,
      'pages' => 1,
    ], $this->tool('news_list')->execute([]));
  }

  public function testThePagination(): void
  {
    $ids = [];
    foreach (['One', 'Two', 'Three', 'Four', 'Five'] as $title)
    {
      $ids[] = $this->news(['title' => $title])->getId();
    }
    sort($ids);
    $this->login('root');
    $result = $this->tool('news_list')->execute(['page' => 2, 'limit' => 2]);

    self::assertSame(array_slice($ids, 2, 2), array_column($result['items'], 'id'));
    self::assertSame(2, $result['page']);
    self::assertSame(2, $result['limit']);
    self::assertSame(5, $result['total']);
    self::assertSame(3, $result['pages']);
  }

  /**
   * As the list of the admin: two news of the same rank keep their place from one page to the next.
   *
   * @param list<string> $order
   * @param list<string> $expected
   *
   * @return void
   */
  #[DataProvider('orders')]
  public function testTheIdentifierIsTheLastOrder(array $order, array $expected): void
  {
    $queryBuilder = null;
    $this->service(EventDispatcherInterface::class)->addListener(AdminEvents::QUERY, static function (QueryAdminEvent $event) use (&$queryBuilder, $order): void {
      $queryBuilder = $event->getQueryBuilder();
      foreach ($order as $field)
      {
        $queryBuilder->addOrderBy("{$event->getRootAlias()}.{$field}", 'DESC');
      }
    });
    $this->login('root');
    $this->tool('news_list')->execute([]);

    self::assertInstanceOf(QueryBuilder::class, $queryBuilder);
    self::assertSame($expected, array_map('strval', $queryBuilder->getDQLPart('orderBy')));
  }

  /**
   * @return iterable<string, array{list<string>, list<string>}>
   */
  public static function orders(): iterable
  {
    yield 'none' => [[], ['root.id ASC']];
    yield 'a field' => [['published'], ['root.published DESC', 'root.id ASC']];
    yield 'the identifier' => [['published', 'id'], ['root.published DESC', 'root.id DESC']];
  }

  public function testTheLimitIsBounded(): void
  {
    $this->news();
    $this->login('root');

    self::assertSame(ListAction::MAX_LIMIT, $this->tool('news_list')->execute(['limit' => 1000])['limit']);
    self::assertSame(1, $this->tool('news_list')->execute(['page' => -3])['page']);
  }

  public function testTheSearchLooksInTheTextFields(): void
  {
    $this->news(['title' => 'Football results']);
    $this->news(['title' => 'Theatre']);
    $this->login('root');
    $result = $this->tool('news_list')->execute(['search' => 'FOOT']);

    self::assertSame(['Football results'], array_column($result['items'], 'label'));
    self::assertSame(1, $result['total']);
  }

  public function testTheSearchLooksInTheId(): void
  {
    $news = $this->news(['title' => 'Football results']);
    $this->news(['title' => 'Theatre']);
    $this->login('root');

    self::assertSame([$news->getId()], array_column($this->tool('news_list')->execute(['search' => $news->getId()])['items'], 'id'));
  }

  public function testTheSearchIgnoresTheExcludedFields(): void
  {
    $this->news(['title' => 'Hello', 'secret' => 'classified']);
    $this->login('root');

    self::assertSame(0, $this->tool('news_list')->execute(['search' => 'classified'])['total']);
  }

  public function testTheSearchIsAParameter(): void
  {
    $this->news(['title' => 'Hello']);
    $this->login('root');

    self::assertSame(0, $this->tool('news_list')->execute(['search' => "' OR 1=1 --"])['total']);
  }

  public function testTheSearchIsLimitedInTheSchema(): void
  {
    $this->login('root');
    $schema = json_decode((string) json_encode($this->tool('news_list')->getDefinition()->inputSchema), true);
    self::assertIsArray($schema);

    self::assertSame(255, ListAction::SEARCH_MAX_LENGTH);
    self::assertSame(['type' => 'string', 'maxLength' => ListAction::SEARCH_MAX_LENGTH], array_intersect_key($schema['properties']['search'], ['type' => true, 'maxLength' => true]));
  }

  public function testTheSearchIsCutOnTheServer(): void
  {
    // The arguments are checked against the schema by the handler of the calls: the tool itself cuts the search
    $this->news(['title' => str_repeat('a', ListAction::SEARCH_MAX_LENGTH)]);
    $this->news(['title' => 'Other']);
    $this->login('root');
    $result = $this->tool('news_list')->execute(['search' => str_repeat('a', ListAction::SEARCH_MAX_LENGTH).'zzz']);

    self::assertSame([str_repeat('a', ListAction::SEARCH_MAX_LENGTH)], array_column($result['items'], 'label'));
  }

  public function testTheSearchIsCutByCharacters(): void
  {
    $title = str_repeat('é', ListAction::SEARCH_MAX_LENGTH);
    $this->news(['title' => $title]);
    $this->login('root');

    self::assertSame(1, $this->tool('news_list')->execute(['search' => "{$title}zzz"])['total']);
  }

  /**
   * literalSearches
   * Searches with the wildcards of LIKE and its escape character: they are searched as such.
   *
   * @return iterable<string, array{string, list<string>}>
   */
  public static function literalSearches(): iterable
  {
    yield 'percent' => ['%', ['100% sure']];
    yield 'percent in a text' => ['0% s', ['100% sure']];
    yield 'underscore' => ['_', ['snake_case']];
    yield 'underscore in a text' => ['e_c', ['snake_case']];
    yield 'escape character' => ['!', ['Wow!']];
    yield 'escaped percent' => ['!%', []];
    yield 'backslash' => ['\\', ['C:\\temp']];
  }

  /**
   * @param list<string> $labels
   */
  #[DataProvider('literalSearches')]
  public function testTheWildcardsAreSearchedAsSuch(string $search, array $labels): void
  {
    foreach (['100% sure', 'snake_case', 'Wow!', 'C:\\temp', 'Plain text', 'snakeXcase'] as $title)
    {
      $this->news(['title' => $title]);
    }
    $this->login('root');
    $labelsFound = array_column($this->tool('news_list')->execute(['search' => $search])['items'], 'label');
    sort($labelsFound);

    self::assertSame($labels, $labelsFound);
  }

  public function testAUserWithTheRightListCanList(): void
  {
    $this->news();
    $this->login('editor');

    self::assertSame(1, $this->tool('news_list')->execute([])['total']);
  }

  public function testAUserWithoutRightCannotList(): void
  {
    $this->login('visitor');

    self::assertNull($this->service(ToolRegistry::class)->get('news_list'));
    self::assertArrayNotHasKey('news_list', $this->service(ToolRegistry::class)->all());
  }
}
