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

use Austral\McpBundle\Tests\Fixtures\McpKernel;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tool\ToolRegistry;

/**
 * Austral List Description Test.
 *
 * The description of <module>_list points to <module>_get only when the user has this tool: the action "get"
 * enabled in the configuration and the right "edit" of the admin module ("editor" has the right "list" only).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListDescriptionTest extends McpTestCase
{
  /**
   * mcpModules
   * The modules of the tests and "news-noget", the action "get" disabled.
   *
   * @return array<string, array<string, mixed>>
   */
  protected static function mcpModules(): array
  {
    return McpKernel::MODULES + ['news-noget' => ['admin_module' => 'news', 'actions' => ['get' => false]]];
  }

  public function testTheDescriptionPointsToTheToolGet(): void
  {
    $this->login('root');

    self::assertArrayHasKey('news_get', $this->service(ToolRegistry::class)->all());
    self::assertStringContainsString('Use news_get to read the fields of one of them.', $this->description('news_list'));
  }

  public function testNoPointerWhenTheActionGetIsDisabled(): void
  {
    $this->login('root');

    $tools = $this->service(ToolRegistry::class)->all();
    self::assertArrayHasKey('news-noget_list', $tools);
    self::assertArrayNotHasKey('news-noget_get', $tools);
    $description = $this->description('news-noget_list');
    self::assertStringNotContainsString('_get', $description);
    self::assertStringContainsString('A search looks in the id and the text fields.', $description);
  }

  public function testNoPointerWithoutTheRightEdit(): void
  {
    $this->login('editor');

    $tools = $this->service(ToolRegistry::class)->all();
    self::assertArrayHasKey('news_list', $tools);
    self::assertArrayNotHasKey('news_get', $tools);
    self::assertStringNotContainsString('_get', $this->description('news_list'));
  }

  /**
   * description
   *
   * @param string $name
   *
   * @return string
   */
  private function description(string $name): string
  {
    return (string) $this->tool($name)->getDefinition()->description;
  }
}
