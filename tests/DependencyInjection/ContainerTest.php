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

namespace Austral\McpBundle\Tests\DependencyInjection;

use Austral\McpBundle\Command\TokenCreateCommand;
use Austral\McpBundle\Command\TokenListCommand;
use Austral\McpBundle\Command\TokenRevokeCommand;
use Austral\McpBundle\Controller\McpController;
use Austral\McpBundle\DependencyInjection\AustralMcpExtension;
use Austral\McpBundle\Module\McpModuleRegistry;
use Austral\McpBundle\Security\AccessTokenHandler;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tests\Fixtures\Security\User;
use Austral\McpBundle\Tool\McpToolInterface;
use Austral\McpBundle\Tool\ToolRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Austral Container Test.
 *
 * The container of an application with the bundle compiles; each service of the bundle is built; the services are
 * declared explicitly (no autowiring, no autoconfiguration), with their tags; only the aliases for security.yaml and
 * the controllers are public.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ContainerTest extends McpTestCase
{
  /**
   * services
   * Services declared by config/services.yaml (the aliases aside).
   *
   * @return iterable<string, array{string}>
   */
  public static function services(): iterable
  {
    foreach (array_keys(self::declaredServices()) as $id)
    {
      yield $id => [$id];
    }
  }

  #[DataProvider('services')]
  public function testEachServiceIsBuilt(string $id): void
  {
    $container = static::getContainer();

    self::assertTrue($container->has($id), "The service {$id} is not in the container.");
    $class = self::extension()->getDefinition($id)->getClass() ?? $id;
    self::assertInstanceOf($class, $container->get($id));
  }

  public function testTheTokenHandlerIsPublic(): void
  {
    $container = self::$kernel?->getContainer();
    self::assertNotNull($container);

    self::assertTrue($container->has('austral.mcp.access_token_handler'));
    self::assertInstanceOf(AccessTokenHandler::class, $container->get('austral.mcp.access_token_handler'));
    self::assertTrue($container->has(McpController::class));
  }

  public function testTheOtherServicesArePrivate(): void
  {
    $container = self::$kernel?->getContainer();
    self::assertNotNull($container);

    foreach (array_keys(self::declaredServices()) as $id)
    {
      if (!self::isController($id))
      {
        self::assertFalse($container->has($id), "The service {$id} is public.");
      }
    }
  }

  public function testTheServicesAreExplicit(): void
  {
    $container = self::extension();

    foreach (array_keys(self::declaredServices()) as $id)
    {
      $definition = $container->getDefinition($id);
      self::assertFalse($definition->isAutowired(), "The service {$id} is autowired.");
      self::assertFalse($definition->isAutoconfigured(), "The service {$id} is autoconfigured.");
      self::assertFalse($definition->isPublic() && !self::isController($id), "The service {$id} is public.");
    }
    self::assertTrue($container->getAlias('austral.mcp.access_token_handler')->isPublic());
    self::assertSame(AccessTokenHandler::class, (string) $container->getAlias('austral.mcp.access_token_handler'));
  }

  public function testTheCommandsAreTagged(): void
  {
    $container = self::extension();

    self::assertSame([['command' => 'austral:mcp:token:create']], $container->getDefinition(TokenCreateCommand::class)->getTag('console.command'));
    self::assertSame([['command' => 'austral:mcp:token:list']], $container->getDefinition(TokenListCommand::class)->getTag('console.command'));
    self::assertSame([['command' => 'austral:mcp:token:revoke']], $container->getDefinition(TokenRevokeCommand::class)->getTag('console.command'));
  }

  public function testTheCommandsAreInTheConsole(): void
  {
    $application = new Application();
    $commands = static::getContainer()->get('console.command_loader');
    self::assertInstanceOf(CommandLoaderInterface::class, $commands);
    $application->setCommandLoader($commands);

    foreach (['austral:mcp:token:create', 'austral:mcp:token:list', 'austral:mcp:token:revoke'] as $name)
    {
      self::assertTrue($application->has($name), "No command {$name}.");
    }
  }

  public function testTheRegistryOfTheToolsIsReset(): void
  {
    self::assertSame([['method' => 'reset']], self::extension()->getDefinition(ToolRegistry::class)->getTag('kernel.reset'));
  }

  public function testTheToolsOfTheApplicationAreTagged(): void
  {
    $container = self::extension();
    $instanceof = $container->getAutoconfiguredInstanceof();

    self::assertArrayHasKey(McpToolInterface::class, $instanceof);
    self::assertSame([AustralMcpExtension::TAG_TOOL => [[]]], $instanceof[McpToolInterface::class]->getTags());
    // A tool of the application (StatsTool, autoconfigured) is a tool of the server
    $this->login('root');
    self::assertNotNull($this->service(ToolRegistry::class)->get('site_stats'));
  }

  public function testTheModulesAreGivenToTheRegistry(): void
  {
    $registry = $this->service(McpModuleRegistry::class);

    self::assertSame(['news', 'news-reader'], array_keys($registry->all()));
    self::assertFalse(static::getContainer()->hasParameter(AustralMcpExtension::PARAMETER_MODULES));
  }

  public function testTheUserOfTheTokensIsResolved(): void
  {
    self::assertSame(McpAccessToken::class, static::getContainer()->getParameter('austral.entity.mcp_access_token.class'));
    $metadata = $this->doctrine()->getClassMetadata(McpAccessToken::class);

    self::assertSame(User::class, $metadata->getAssociationTargetClass('user'));
  }

  /**
   * isController
   * The controllers are public (the controller resolver reads them from the container).
   *
   * @param string $id
   *
   * @return bool
   */
  private static function isController(string $id): bool
  {
    return self::extension()->getDefinition($id)->hasTag('controller.service_arguments');
  }

  /**
   * declaredServices
   * Services declared by config/services.yaml (the aliases aside), by id.
   *
   * @return array<string, Definition>
   */
  private static function declaredServices(): array
  {
    $definitions = self::extension()->getDefinitions();
    unset($definitions['service_container']);

    return $definitions;
  }

  /**
   * extension
   * The services of the bundle as its extension loads them, before the compilation.
   *
   * @return ContainerBuilder
   */
  private static function extension(): ContainerBuilder
  {
    $container = new ContainerBuilder();
    new AustralMcpExtension()->load([], $container);
    self::assertInstanceOf(Definition::class, $container->getDefinition(ToolRegistry::class));

    return $container;
  }
}
