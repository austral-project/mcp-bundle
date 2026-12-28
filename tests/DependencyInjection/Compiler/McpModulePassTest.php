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

namespace Austral\McpBundle\Tests\DependencyInjection\Compiler;

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\McpBundle\DependencyInjection\AustralMcpExtension;
use Austral\McpBundle\DependencyInjection\Compiler\McpModulePass;
use Austral\McpBundle\Module\McpModuleRegistry;
use Austral\McpBundle\Module\ModuleToolFactory;
use Austral\McpBundle\Tests\Fixtures\Admin\NewsAdmin;
use Austral\McpBundle\Tests\Fixtures\Module\InvalidActionProvider;
use Austral\McpBundle\Tests\Fixtures\Module\PublishAction;
use Austral\McpBundle\Tests\Fixtures\Tool\StatsTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Austral Mcp Module Pass Test.
 *
 * A mistake in "austral_mcp.modules" fails at the compilation of the container, with a clear message: an admin
 * module that does not exist, is not a module of entities or has variants, an extra action with a wrong name or
 * that is not an action, a tagged tool that is not a tool.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpModulePassTest extends TestCase
{
  public function testTheModulesAreNormalized(): void
  {
    $container = self::container([
      'news' => [
        'admin_module' => '/news/',
        'description' => '',
        'actions' => ['list' => true, 'get' => true, 'update' => false],
        'fields' => ['exclude' => ['secret', 'secret'], 'descriptions' => ['title' => 'Short']],
        'extra_actions' => ['publish' => PublishAction::class, 'summary' => false],
      ],
      'news-reader' => ['admin_module' => 'news'],
    ]);
    new McpModulePass()->process($container);

    self::assertSame([
      'news' => [
        'name' => 'news',
        'admin_module' => 'news',
        'description' => null,
        'actions' => ['list', 'get'],
        'exclude' => ['secret'],
        'descriptions' => ['title' => 'Short'],
        'extra_actions' => ['publish' => PublishAction::class],
        'disabled_actions' => ['summary'],
      ],
      'news-reader' => [
        'name' => 'news-reader',
        'admin_module' => 'news',
        'description' => null,
        'actions' => ['list', 'get', 'update'],
        'exclude' => [],
        'descriptions' => [],
        'extra_actions' => [],
        'disabled_actions' => [],
      ],
    ], $container->getDefinition(McpModuleRegistry::class)->getArgument('$rawDefinitions'));
    self::assertFalse($container->hasParameter(AustralMcpExtension::PARAMETER_MODULES));
  }

  public function testAClassOfExtraActionBecomesAServiceOfTheLocator(): void
  {
    $container = self::container(['news' => ['admin_module' => 'news', 'extra_actions' => ['publish' => PublishAction::class]]]);
    new McpModulePass()->process($container);

    self::assertTrue($container->hasDefinition(PublishAction::class));
    $locator = $container->getDefinition(ModuleToolFactory::class)->getArgument('$extraActions');
    self::assertInstanceOf(Reference::class, $locator);
  }

  public function testAServiceOfExtraActionIsKept(): void
  {
    $container = self::container(['news' => ['admin_module' => 'news', 'extra_actions' => ['publish' => 'app.publish']]]);
    $definition = new Definition(PublishAction::class);
    $container->setDefinition('app.publish', $definition);
    new McpModulePass()->process($container);

    self::assertSame($definition, $container->getDefinition('app.publish'));
    self::assertFalse($container->hasDefinition(PublishAction::class));
  }

  public function testNothingIsDoneWithoutTheRegistry(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter(AustralMcpExtension::PARAMETER_MODULES, ['news' => ['admin_module' => 'unknown']]);
    new McpModulePass()->process($container);

    self::assertTrue($container->hasParameter(AustralMcpExtension::PARAMETER_MODULES));
  }

  public function testNoModuleIsExposedWithoutConfiguration(): void
  {
    $container = self::container([]);
    new McpModulePass()->process($container);

    self::assertSame([], $container->getDefinition(McpModuleRegistry::class)->getArgument('$rawDefinitions'));
  }

  public function testAnUnknownAdminModuleIsRefused(): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The MCP module "news" references the admin module "articles", which does not exist.');
    new McpModulePass()->process(self::container(['news' => ['admin_module' => 'articles']]));
  }

  public function testAModuleWithoutEntityIsRefused(): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The MCP module "dashboard" references the admin module "dashboard", which is not a module of entities');
    new McpModulePass()->process(self::container(['dashboard' => ['admin_module' => 'dashboard']]));
  }

  public function testAModuleWithVariantsIsRefused(): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The MCP module "pages" references the admin module "pages", whose variants are not supported by the MCP server.');
    new McpModulePass()->process(self::container(['pages' => ['admin_module' => 'pages']]));
  }

  /**
   * invalidActions
   *
   * @return iterable<string, array{string}>
   */
  public static function invalidActions(): iterable
  {
    yield 'uppercase' => ['Publish'];
    yield 'space' => ['to publish'];
    yield 'generic list' => ['list'];
    yield 'generic get' => ['get'];
    yield 'generic update' => ['update'];
  }

  #[DataProvider('invalidActions')]
  public function testTheNameOfAnExtraActionIsChecked(string $action): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage(\sprintf('The extra action "%s" of the MCP module "news" is not a valid name', $action));
    new McpModulePass()->process(self::container(['news' => ['admin_module' => 'news', 'extra_actions' => [$action => PublishAction::class]]]));
  }

  public function testAnExtraActionIsAServiceAClassOrFalse(): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The extra action "publish" of the MCP module "news" ("") is neither a service nor a class.');
    new McpModulePass()->process(self::container(['news' => ['admin_module' => 'news', 'extra_actions' => ['publish' => true]]]));
  }

  public function testAnExtraActionMustExist(): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The extra action "publish" of the MCP module "news" ("App\Mcp\Missing") is neither a service nor a class.');
    new McpModulePass()->process(self::container(['news' => ['admin_module' => 'news', 'extra_actions' => ['publish' => 'App\Mcp\Missing']]]));
  }

  public function testAnExtraActionMustImplementTheInterface(): void
  {
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The extra action "publish" of the MCP module "news" ("'.StatsTool::class.'") must implement Austral\McpBundle\Module\Action\McpModuleActionInterface.');
    new McpModulePass()->process(self::container(['news' => ['admin_module' => 'news', 'extra_actions' => ['publish' => StatsTool::class]]]));
  }

  public function testTheNameOfATool(): void
  {
    $name = str_repeat('n', 125);
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage("The name of the tool \"{$name}_list\" is longer than 128 characters");
    new McpModulePass()->process(self::container([$name => ['admin_module' => 'news']]));
  }

  public function testTwoModulesCannotGiveTheSameToolName(): void
  {
    // "news" + extra action "reader_list" and "news_reader" + generic action "list": both "news_reader_list"
    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The MCP modules "news" and "news_reader" both give a tool named "news_reader_list": rename a module or an extra action.');
    new McpModulePass()->process(self::container([
      'news' => ['admin_module' => 'news', 'extra_actions' => ['reader_list' => PublishAction::class]],
      'news_reader' => ['admin_module' => 'news'],
    ]));
  }

  public function testTheSameToolNameIsAllowedWhenTheGenericActionIsDisabled(): void
  {
    $container = self::container([
      'news' => ['admin_module' => 'news', 'extra_actions' => ['reader_list' => PublishAction::class]],
      'news_reader' => ['admin_module' => 'news', 'actions' => ['list' => false]],
    ]);
    new McpModulePass()->process($container);

    $definitions = $container->getDefinition(McpModuleRegistry::class)->getArgument('$rawDefinitions');
    self::assertIsArray($definitions);
    self::assertSame(['get', 'update'], $definitions['news_reader']['actions']);
  }

  public function testATaggedToolMustImplementTheInterface(): void
  {
    $container = self::container([]);
    $container->register('app.not_a_tool', PublishAction::class)->addTag(AustralMcpExtension::TAG_TOOL);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The service "app.not_a_tool" tagged "austral.mcp.tool" must implement Austral\McpBundle\Tool\McpToolInterface.');
    new McpModulePass()->process($container);
  }

  public function testATaggedToolWithoutClassIsRefused(): void
  {
    $container = self::container([]);
    $container->register('app.missing_tool', 'App\Mcp\MissingTool')->addTag(AustralMcpExtension::TAG_TOOL);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The class of the service "app.missing_tool" cannot be found.');
    new McpModulePass()->process($container);
  }

  public function testATaggedModuleActionProviderMustImplementTheInterface(): void
  {
    $container = self::container([]);
    $container->register('app.not_a_provider', PublishAction::class)->addTag(AustralMcpExtension::TAG_MODULE_ACTION_PROVIDER);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('The service "app.not_a_provider" tagged "austral.mcp.module_action_provider" must implement Austral\McpBundle\Module\Action\McpModuleActionProviderInterface.');
    new McpModulePass()->process($container);
  }

  public function testATaggedModuleActionProviderIsAccepted(): void
  {
    $container = self::container([]);
    $container->register('app.provider', InvalidActionProvider::class)->addTag(AustralMcpExtension::TAG_MODULE_ACTION_PROVIDER);
    new McpModulePass()->process($container);

    self::assertTrue($container->hasDefinition('app.provider'));
  }

  public function testATaggedToolIsAccepted(): void
  {
    $container = self::container([]);
    $container->register('app.stats', StatsTool::class)->addTag(AustralMcpExtension::TAG_TOOL);
    new McpModulePass()->process($container);

    self::assertTrue($container->hasDefinition('app.stats'));
  }

  /**
   * container
   * The modules of the admin as ModuleRegistryPass of admin-bundle leaves them: "news" (entities), "dashboard" (a
   * page) and "pages" (entities with variants).
   *
   * @param array<string, array<string, mixed>> $modules Configuration "austral_mcp.modules"
   *
   * @return ContainerBuilder
   */
  private static function container(array $modules): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->register(ModuleRegistry::class, ModuleRegistry::class)->setArgument('$rawDefinitions', [
      'news' => ['admin' => NewsAdmin::class, 'entity_manager' => 'app.news_entity_manager', 'variant_providers' => []],
      'dashboard' => ['admin' => null, 'entity_manager' => null, 'variant_providers' => []],
      'pages' => ['admin' => NewsAdmin::class, 'entity_manager' => 'app.page_entity_manager', 'variant_providers' => ['app.domain_variant']],
    ]);
    $container->register(McpModuleRegistry::class, McpModuleRegistry::class)->setArgument('$rawDefinitions', []);
    $container->register(ModuleToolFactory::class, ModuleToolFactory::class)->setArgument('$extraActions', null);
    $container->setParameter(AustralMcpExtension::PARAMETER_MODULES, $modules);

    return $container;
  }
}
