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

use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tool\ToolRegistry;

/**
 * Austral Get Action Test.
 *
 * The tool news_get: the fields of a news exposed by the module (those of the form, less the excluded ones). It
 * needs the right "edit" of the module, as the form of the admin: "editor" has only the right "list".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GetActionTest extends McpTestCase
{
  public function testTheDefinitionOfTheTool(): void
  {
    $this->login('root');
    $definition = $this->tool('news_get')->getDefinition();

    self::assertSame(['id'], $definition->inputSchema['required']);
    self::assertNotNull($definition->outputSchema);
    self::assertSame(['id', 'label', 'fields'], $definition->outputSchema['required']);
    self::assertSame(['title', 'subtitle', 'content', 'published', 'category', 'views', 'publishedAt'], array_keys($definition->outputSchema['properties']['fields']['properties']));
    self::assertNotNull($definition->annotations);
    self::assertTrue($definition->annotations->readOnlyHint);
  }

  public function testTheFieldsOfANews(): void
  {
    $news = $this->news([
      'title' => 'Hello',
      'content' => '<p>World</p>',
      'published' => true,
      'category' => 'sport',
      'views' => 12,
      'publishedAt' => new \DateTime('2026-12-09'),
      'accessCode' => '1234',
    ]);
    $this->login('root');

    self::assertEquals([
      'id' => $news->getId(),
      'label' => 'Hello',
      'fields' => [
        'title' => 'Hello',
        'subtitle' => null,
        'content' => '<p>World</p>',
        'published' => true,
        'category' => 'sport',
        'views' => 12,
        'publishedAt' => '2026-12-09',
      ],
    ], $this->tool('news_get')->execute(['id' => $news->getId()]));
  }

  public function testTheExcludedFieldsAreNotRead(): void
  {
    $news = $this->news(['secret' => 'classified']);
    $this->login('root');
    $result = $this->tool('news_get')->execute(['id' => $news->getId()]);

    self::assertIsArray($result);
    self::assertIsArray($result['fields']);
    self::assertArrayNotHasKey('secret', $result['fields']);
    self::assertArrayNotHasKey('accessCode', $result['fields']);
    self::assertStringNotContainsString('classified', (string) json_encode($result));
  }

  public function testAnUnknownIdIsAnErrorOfTheTool(): void
  {
    $this->login('root');

    try
    {
      $this->tool('news_get')->execute(['id' => 'unknown']);
      self::fail('No error for an unknown id.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.not_found', $exception->getMessageKey());
      self::assertSame(['%id%' => 'unknown'], $exception->getParameters());
    }
  }

  public function testAnotherModuleOnTheSameAdminModule(): void
  {
    $news = $this->news(['title' => 'Hello']);
    $this->login('root');
    $result = $this->tool('news-reader_get')->execute(['id' => $news->getId()]);

    self::assertIsArray($result);
    self::assertIsArray($result['fields']);
    // news-reader excludes nothing
    self::assertSame('s3cret', $result['fields']['secret']);
  }

  public function testAUserWithoutTheRightEditCannotRead(): void
  {
    $this->login('editor');
    $registry = $this->service(ToolRegistry::class);

    self::assertNotNull($registry->get('news_list'));
    self::assertNull($registry->get('news_get'));
    self::assertArrayNotHasKey('news_get', $registry->all());
  }
}
