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

namespace Austral\McpBundle\Tests\Tool;

use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\McpModuleRegistry;
use Austral\McpBundle\Module\ModuleToolFactory;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tests\Fixtures\Tool\StatsTool;
use Austral\McpBundle\Tool\McpToolInterface;
use Austral\McpBundle\Tool\ToolRegistry;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Tool Registry Test.
 *
 * The tools granted to the user of the request: those of the MCP modules (with the rights of the admin) and the
 * tools that are not based on a module (with their role). They are built at their first use, kept for the request
 * and forgotten by reset(); two tools cannot have the same name.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ToolRegistryTest extends McpTestCase
{
  public function testTheToolsOfRoot(): void
  {
    $this->login('root');

    self::assertSame(
      ['news_list', 'news_get', 'news_update', 'news_publish', 'news-reader_list', 'news-reader_get', 'site_stats'],
      array_keys($this->service(ToolRegistry::class)->all()),
    );
  }

  public function testAUserWithoutRightOnTheModulesHasOnlyTheToolsOfItsRole(): void
  {
    $this->login('visitor');

    self::assertSame(['site_stats'], array_keys($this->service(ToolRegistry::class)->all()));
  }

  public function testTheExtraActionNeedsItsRight(): void
  {
    $this->login('editor');
    $registry = $this->service(ToolRegistry::class);

    // "editor" has the right "list" only, the action "publish" needs "edit"
    self::assertNull($registry->get('news_publish'));
    $this->login('root');
    $publish = $this->tool('news_publish');
    self::assertSame('Publishes a news. News of the site.', $publish->getDefinition()->description);
    self::assertSame('published 42', $publish->execute(['id' => '42']));
  }

  public function testAToolWithoutModuleNeedsItsRole(): void
  {
    $this->login('root');
    $registry = $this->registry([new StatsTool('admin_stats', 'ROLE_ADMIN_ACCESS'), new StatsTool('root_stats', 'ROLE_ROOT')]);
    self::assertNotNull($registry->get('root_stats'));
    self::assertArrayHasKey('root_stats', $registry->all());

    $this->login('visitor');
    $registry = $this->registry([new StatsTool('admin_stats', 'ROLE_ADMIN_ACCESS'), new StatsTool('root_stats', 'ROLE_ROOT')]);
    self::assertNull($registry->get('root_stats'));
    self::assertNotNull($registry->get('admin_stats'));
    self::assertSame(['admin_stats'], array_keys($registry->all()));
  }

  public function testTheDefinitionOfAToolWithoutModule(): void
  {
    $this->login('root');
    $tool = $this->tool('site_stats');

    self::assertSame('site_stats', $tool->getName());
    self::assertSame('Statistics of the site.', $tool->getDefinition()->description);
    self::assertSame(['type' => 'object', 'properties' => ['day' => ['type' => 'string']], 'additionalProperties' => false], $tool->getDefinition()->inputSchema);
    self::assertSame(['visits' => 42], $tool->execute([]));
  }

  public function testTheErrorOfAToolIsKept(): void
  {
    $this->login('root');
    $tool = $this->registry([new StatsTool('failing', 'ROLE_ADMIN_ACCESS', 'fail')])->get('failing');
    self::assertNotNull($tool);

    $this->expectException(McpToolException::class);
    $tool->execute([]);
  }

  public function testTheToolsAreBuiltAtTheirFirstUse(): void
  {
    $tool = new StatsTool();
    $this->login('root');
    $registry = $this->registry([$tool]);
    self::assertSame(0, $tool->nameCalls);

    $registry->all();
    $calls = $tool->nameCalls;
    self::assertGreaterThan(0, $calls);
    $registry->all();
    $registry->get('site_stats');
    self::assertSame($calls, $tool->nameCalls, 'The tools are kept for the request.');
  }

  public function testResetForgetsTheToolsOfTheRequest(): void
  {
    $this->login('root');
    $registry = $this->service(ToolRegistry::class);
    self::assertArrayHasKey('news_update', $registry->all());

    // Another user in the same process (kernel.reset between the requests)
    $this->login('visitor');
    self::assertSame(['site_stats'], array_keys($registry->all()));
  }

  public function testResetBuildsTheToolsAgain(): void
  {
    $this->login('root');
    $tool = new StatsTool();
    $registry = $this->registry([$tool]);
    $registry->all();
    $calls = $tool->nameCalls;

    $registry->reset();
    $registry->all();
    self::assertGreaterThan($calls, $tool->nameCalls);
  }

  public function testAnUnknownTool(): void
  {
    $this->login('root');

    self::assertNull($this->service(ToolRegistry::class)->get('unknown'));
  }

  public function testTwoToolsCannotHaveTheSameName(): void
  {
    $this->login('root');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Two MCP tools are named "twice"');
    $this->registry([new StatsTool('twice'), new StatsTool('twice')])->all();
  }

  public function testAToolCannotHaveTheNameOfAToolOfAModule(): void
  {
    $this->login('visitor');

    // Even when the tool of the module is not granted to the user
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Two MCP tools are named "news_list"');
    $this->registry([new StatsTool('news_list')])->all();
  }

  public function testGetFindsATwiceNamedToolOfAModule(): void
  {
    $this->login('root');
    $registry = $this->registry([new StatsTool('news_list')]);

    // get() builds only the tool asked, but every name is checked
    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Two MCP tools are named "news_list" ('.StatsTool::class.' and the MCP module "news").');
    $registry->get('news_get');
  }

  public function testGetFindsATwiceNamedToolWithoutModule(): void
  {
    $this->login('root');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Two MCP tools are named "twice" ('.StatsTool::class.' and '.StatsTool::class.').');
    $this->registry([new StatsTool('twice'), new StatsTool('twice')])->get('twice');
  }

  public function testTheNameOfAToolIsChecked(): void
  {
    $this->login('root');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The name "site stats" of the MCP tool');
    $this->registry([new StatsTool('site stats')])->all();
  }

  /**
   * registry
   * A registry with the modules of the application and the tools given.
   *
   * @param list<McpToolInterface> $tools
   *
   * @return ToolRegistry
   */
  private function registry(array $tools): ToolRegistry
  {
    return new ToolRegistry(
      $this->service(McpModuleRegistry::class),
      $this->service(ModuleToolFactory::class),
      $tools,
      $this->service(AuthorizationCheckerInterface::class),
      $this->service(RequestStack::class),
    );
  }
}
