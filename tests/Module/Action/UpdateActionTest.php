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

use Austral\AdminBundle\Module\ModuleAction;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Sanitizer\WysiwygSanitizer;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tool\ToolRegistry;

/**
 * Austral Update Action Test.
 *
 * The tool news_update: only the fields sent change, only the exposed fields are accepted, the HTML is cleaned,
 * the form of the admin validates the values (nothing is saved when they are not valid). It needs the right "edit"
 * of the module: "editor" has it here.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class UpdateActionTest extends McpTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function editorActions(): array
  {
    return [ModuleAction::LIST, ModuleAction::EDIT];
  }

  public function testTheDefinitionOfTheTool(): void
  {
    $this->login('root');
    $definition = $this->tool('news_update')->getDefinition();
    $fields = $definition->inputSchema['properties']['fields'];

    self::assertSame(['id', 'fields'], $definition->inputSchema['required']);
    self::assertSame(['title', 'subtitle', 'content', 'published', 'category', 'views', 'publishedAt'], array_keys($fields['properties']));
    self::assertFalse($fields['additionalProperties']);
    self::assertSame(1, $fields['minProperties']);
    self::assertNotNull($definition->annotations);
    self::assertFalse($definition->annotations->readOnlyHint);
  }

  public function testOnlyTheFieldsSentChange(): void
  {
    $news = $this->news(['title' => 'Hello', 'content' => '<p>World</p>', 'category' => 'culture', 'views' => 3]);
    $this->login('editor');
    $result = $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => ['views' => 12, 'published' => true]]);

    $saved = $this->reload($news);
    self::assertSame(12, $saved->getViews());
    self::assertTrue($saved->getPublished());
    self::assertSame('Hello', $saved->getTitle());
    self::assertSame('<p>World</p>', $saved->getContent());
    self::assertSame('culture', $saved->getCategory());
    self::assertSame('s3cret', $saved->getSecret());
    // The tool returns the fields after the change
    self::assertIsArray($result);
    self::assertIsArray($result['fields']);
    self::assertSame(12, $result['fields']['views']);
    self::assertSame('Hello', $result['fields']['title']);
  }

  public function testAFieldCanBeEmptiedOrUnchecked(): void
  {
    $news = $this->news(['category' => 'sport', 'published' => true]);
    $this->login('root');
    $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => ['category' => null, 'published' => false]]);

    $saved = $this->reload($news);
    self::assertNull($saved->getCategory());
    self::assertFalse($saved->getPublished());
  }

  public function testADate(): void
  {
    $news = $this->news();
    $this->login('root');
    $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => ['publishedAt' => '2026-12-24']]);

    self::assertSame('2026-12-24', $this->reload($news)->getPublishedAt()?->format('Y-m-d'));
  }

  public function testTheHtmlIsCleaned(): void
  {
    $news = $this->news();
    $this->login('root');
    $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => [
      'content' => '<p style="color: red; position: fixed" onclick="steal()">Hi <script>alert(1)</script><b>bold</b></p><a href="javascript:alert(1)">x</a>',
    ]]);

    self::assertSame('<p style="color: red;">Hi <b>bold</b></p><a rel="noopener noreferrer">x</a>', $this->reload($news)->getContent());
  }

  public function testAnHtmlTooLongIsRefusedAndNothingIsSaved(): void
  {
    $news = $this->news(['title' => 'Hello', 'content' => '<p>World</p>']);
    $this->login('root');

    try
    {
      $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => [
        'title' => 'Changed',
        'content' => '<p>'.str_repeat('a', WysiwygSanitizer::MAX_INPUT_LENGTH).'</p>',
      ]]);
      self::fail('An HTML longer than 64 KiB was accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.html_too_long', $exception->getMessageKey());
      self::assertSame(['%max%' => '65536'], $exception->getParameters());
    }
    $this->doctrine()->flush();
    $saved = $this->reload($news);
    self::assertSame('Hello', $saved->getTitle());
    self::assertSame('<p>World</p>', $saved->getContent());
  }

  public function testAnHtmlThatCannotBeCleanedIsRefusedAndNothingIsSaved(): void
  {
    $news = $this->news(['title' => 'Hello', 'content' => '<p>World</p>']);
    $this->login('root');

    try
    {
      $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => ['title' => 'Changed', 'content' => '<<script></script>script>alert(1)</script>']]);
      self::fail('A script rebuilt by a removal was accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.html_invalid', $exception->getMessageKey());
    }
    $this->doctrine()->flush();
    $saved = $this->reload($news);
    self::assertSame('Hello', $saved->getTitle());
    self::assertSame('<p>World</p>', $saved->getContent());
  }

  public function testAnExcludedFieldIsRefused(): void
  {
    $news = $this->news();
    $this->login('root');

    try
    {
      $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => ['title' => 'Changed', 'secret' => 'hacked']]);
      self::fail('An excluded field was accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.unknown_field', $exception->getMessageKey());
      self::assertSame(['%field%' => 'secret'], $exception->getParameters());
    }
    $saved = $this->reload($news);
    self::assertSame('s3cret', $saved->getSecret());
    self::assertSame('Hello', $saved->getTitle());
  }

  public function testAFieldOutsideTheFormIsRefused(): void
  {
    $news = $this->news();
    $this->login('root');

    $this->expectException(McpToolException::class);
    $this->expectExceptionMessage('mcp.errors.unknown_field');
    $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => ['accessCode' => '0000']]);
  }

  public function testNothingToUpdate(): void
  {
    $news = $this->news();
    $this->login('root');

    $this->expectException(McpToolException::class);
    $this->expectExceptionMessage('mcp.errors.nothing_to_update');
    $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => []]);
  }

  public function testInvalidValuesAreNotSaved(): void
  {
    $news = $this->news(['title' => 'Hello', 'views' => 3]);
    $this->login('root');

    try
    {
      $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => ['title' => str_repeat('a', 80), 'views' => 50]]);
      self::fail('Invalid values were accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.invalid', $exception->getMessageKey());
      $errors = $exception->getDetails()['errors'] ?? null;
      self::assertIsArray($errors);
      self::assertSame(['title'], array_keys($errors));
    }
    // Nothing saved, even by a later flush of the request
    $this->doctrine()->flush();
    $saved = $this->reload($news);
    self::assertSame('Hello', $saved->getTitle());
    self::assertSame(3, $saved->getViews());
  }

  public function testAnUnknownIdIsAnErrorOfTheTool(): void
  {
    $this->login('root');

    $this->expectException(McpToolException::class);
    $this->expectExceptionMessage('mcp.errors.not_found');
    $this->tool('news_update')->execute(['id' => 'unknown', 'fields' => ['title' => 'Changed']]);
  }

  public function testAReadOnlyModuleHasNoUpdate(): void
  {
    $this->login('root');
    $registry = $this->service(ToolRegistry::class);

    self::assertNotNull($registry->get('news-reader_get'));
    self::assertNull($registry->get('news-reader_update'));
    self::assertArrayNotHasKey('news-reader_update', $registry->all());
  }

  public function testAUserWithoutRightCannotUpdate(): void
  {
    $this->login('visitor');

    self::assertNull($this->service(ToolRegistry::class)->get('news_update'));
  }
}
