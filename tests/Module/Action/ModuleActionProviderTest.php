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

use Austral\McpBundle\DependencyInjection\AustralMcpExtension;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\Action\McpModuleActionProviderInterface;
use Austral\McpBundle\Module\McpModuleRegistry;
use Austral\McpBundle\Module\ModuleToolFactory;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Tests\Fixtures\McpKernel;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tests\Fixtures\Module\CollidingActionProvider;
use Austral\McpBundle\Tests\Fixtures\Module\CompetingActionProvider;
use Austral\McpBundle\Tests\Fixtures\Module\DuplicateActionProvider;
use Austral\McpBundle\Tests\Fixtures\Module\InvalidActionProvider;
use Austral\McpBundle\Tests\Fixtures\Module\MorphingAction;
use Austral\McpBundle\Tests\Fixtures\Module\MorphingActionProvider;
use Austral\McpBundle\Tests\Fixtures\Module\NewsActionProvider;
use Austral\McpBundle\Tests\Fixtures\Module\PublishAction;
use Austral\McpBundle\Tool\ToolRegistry;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The actions given to the MCP modules by the providers of the application (McpModuleActionProviderInterface):
 * NewsActionProvider ("summary", read only, refused by the module "news-reader") and CompetingActionProvider
 * ("publish", the extra action of the configuration of "news" has priority).
 */
final class ModuleActionProviderTest extends McpTestCase
{
  /**
   * @var list<class-string>|null providers of the application of the test, NewsActionProvider and CompetingActionProvider
   *                              by default
   */
  private static ?array $providers = null;

  /**
   * @var array<string, array<string, mixed>>|null configuration "austral_mcp.modules" of the test, the default one by
   *                                               default
   */
  private static ?array $modules = null;

  /**
   * {@inheritDoc}
   *
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new McpKernel('test', false, self::$modules ?? static::mcpModules(), providers: self::$providers ?? [NewsActionProvider::class, CompetingActionProvider::class]);
  }

  /**
   * {@inheritDoc}
   */
  protected function tearDown(): void
  {
    self::$providers = null;
    self::$modules = null;
    parent::tearDown();
  }

  public function testTheActionsOfTheProvidersAreTools(): void
  {
    $this->login('root');

    self::assertSame(
      ['news_list', 'news_get', 'news_update', 'news_publish', 'news_summary', 'news-reader_list', 'news-reader_get', 'news-reader_publish', 'site_stats'],
      array_keys($this->service(ToolRegistry::class)->all()),
      'news-reader_summary is refused by its action (forModule()).',
    );
  }

  public function testTheProvidersAreAutoconfigured(): void
  {
    $container = new ContainerBuilder();
    new AustralMcpExtension()->load([], $container);
    $instanceof = $container->getAutoconfiguredInstanceof();

    self::assertArrayHasKey(McpModuleActionProviderInterface::class, $instanceof);
    self::assertSame([AustralMcpExtension::TAG_MODULE_ACTION_PROVIDER => [[]]], $instanceof[McpModuleActionProviderInterface::class]->getTags());
    self::assertSame([['method' => 'reset']], $container->getDefinition(ModuleToolFactory::class)->getTag('kernel.reset'));
  }

  public function testTheToolOfAProvidedAction(): void
  {
    $news = $this->news(['title' => 'Provided']);
    $this->login('root');
    $tool = $this->tool('news_summary');

    self::assertSame('Summary of a news. News of the site.', $tool->getDefinition()->description);
    self::assertSame('Id of an entity of news.', $tool->getDefinition()->inputSchema['properties']['id']['description'] ?? null, 'The action knows the module of the admin (forModule()).');
    self::assertTrue($tool->getDefinition()->annotations?->readOnlyHint);
    self::assertSame(['title' => 'Provided'], $tool->execute(['id' => (string) $news->getId()]));
  }

  public function testAnUnknownEntityIsNotFound(): void
  {
    $this->login('root');

    $this->expectException(McpToolException::class);
    $this->expectExceptionMessage('mcp.errors.not_found');
    $this->tool('news_summary')->execute(['id' => 'unknown']);
  }

  public function testTheProvidedActionNeedsItsRight(): void
  {
    // "editor" has the right "list" of the news, "summary" needs it
    $this->login('editor');
    $registry = $this->service(ToolRegistry::class);
    self::assertNotNull($registry->get('news_summary'));

    $this->login('visitor');
    self::assertNull($this->service(ToolRegistry::class)->get('news_summary'));
  }

  public function testTheActionOfTheConfigurationHasPriority(): void
  {
    $this->login('root');

    self::assertSame('published 42', $this->tool('news_publish')->execute(['id' => '42']));
    // The module "news-reader" has no extra action "publish" in the configuration: the one of the provider
    self::assertSame('Summary of a news.', $this->tool('news-reader_publish')->getDefinition()->description);
  }

  public function testTheScopeOfAProvidedAction(): void
  {
    $registry = $this->service(ToolRegistry::class);

    self::assertSame(Scope::READ, $registry->requiredScope('news_summary'));
    self::assertSame(Scope::READ, $registry->requiredScope('news-reader_publish'));
    self::assertSame(Scope::WRITE, $registry->requiredScope('news_publish'), 'The extra action of the configuration changes the content.');
  }

  public function testTwoProvidersCannotGiveTheSameAction(): void
  {
    $factory = $this->factory([NewsActionProvider::class, DuplicateActionProvider::class]);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage(\sprintf('The providers %s and %s both give an action "summary" to the MCP module "news".', NewsActionProvider::class, DuplicateActionProvider::class));
    $factory->names($this->service(McpModuleRegistry::class)->all()['news']);
  }

  public function testAProvidedActionCannotHaveTheNameOfAGenericAction(): void
  {
    $factory = $this->factory([InvalidActionProvider::class]);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage(\sprintf('The action "get" given by %s to the MCP module "news" is not a valid name', InvalidActionProvider::class));
    $factory->names($this->service(McpModuleRegistry::class)->all()['news']);
  }

  public function testAnActionOfAProviderIsDisabledByTheConfiguration(): void
  {
    $modules = McpKernel::MODULES;
    $modules['news-reader']['extra_actions'] = ['publish' => false];
    $this->factory([NewsActionProvider::class, CompetingActionProvider::class], $modules);
    $this->login('root');

    $names = array_keys($this->service(ToolRegistry::class)->all());
    self::assertNotContains('news-reader_publish', $names, '"extra_actions": {publish: false}.');
    self::assertContains('news_publish', $names, 'The other modules keep it.');
    self::assertContains('news_summary', $names);
  }

  public function testAGenericActionDisabledDoesNotDisableTheActionsOfTheProviders(): void
  {
    $modules = McpKernel::MODULES;
    $modules['news']['actions'] = ['get' => false];
    $this->factory([NewsActionProvider::class], $modules);
    $this->login('root');

    $names = array_keys($this->service(ToolRegistry::class)->all());
    self::assertNotContains('news_get', $names);
    self::assertContains('news_summary', $names);
  }

  public function testTheActionOfAModuleKeepsItsClass(): void
  {
    $this->factory([MorphingActionProvider::class]);
    $this->login('root');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage(\sprintf('The action "morph" of the MCP module "news" (%s) gives an action of another class (%s) for the module: forModule() must keep its class.', MorphingAction::class, PublishAction::class));
    $this->service(ToolRegistry::class)->get('news_morph');
  }

  public function testTwoModulesCannotGiveTheSameToolName(): void
  {
    $this->factory([CollidingActionProvider::class], ['news' => McpKernel::MODULES['news'], 'news_reader' => ['admin_module' => 'news']]);
    $this->login('root');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('Two MCP tools are named "news_reader_list" (the MCP modules "news" and "news_reader").');
    $this->service(ToolRegistry::class)->all();
  }

  public function testResetAsksTheProvidersAgain(): void
  {
    $factory = $this->service(ModuleToolFactory::class);
    $news = $this->service(McpModuleRegistry::class)->all()['news'];

    self::assertArrayHasKey('news_summary', $factory->names($news));
    $factory->reset();
    self::assertArrayHasKey('news_summary', $factory->names($news));
  }

  /**
   * factory
   * The factory of the tools of the modules of an application with other providers (and other modules).
   *
   * @param list<class-string>                       $providers
   * @param array<string, array<string, mixed>>|null $modules   Configuration "austral_mcp.modules", the one of the test by default
   *
   * @return ModuleToolFactory
   */
  private function factory(array $providers, ?array $modules = null): ModuleToolFactory
  {
    self::$providers = $providers;
    self::$modules = $modules;
    // A new application, its schema and its users
    self::ensureKernelShutdown();
    $this->setUp();

    return $this->service(ModuleToolFactory::class);
  }
}
