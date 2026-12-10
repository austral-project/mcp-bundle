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

namespace Austral\McpBundle\Tests\Bridge\Admin;

use Austral\AdminBundle\Event\AdminEvents;
use Austral\McpBundle\Bridge\Admin\AccessTokenAdmin;
use Austral\McpBundle\Bridge\Admin\Controller\AccountTokenController;
use Austral\McpBundle\Bridge\Admin\Listener\AccountPageListener;
use Austral\McpBundle\DependencyInjection\AustralMcpExtension;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Austral Bridge Container Test.
 *
 * The bridge with admin-bundle (config/bridge/admin.yaml) is loaded only when AustralAdminBundle is enabled; its
 * services are explicit, built, tagged, and private but the controller.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BridgeContainerTest extends McpTestCase
{
  /**
   * services
   *
   * @return iterable<string, array{class-string}>
   */
  public static function services(): iterable
  {
    foreach ([AccessTokenAdmin::class, AccountPageListener::class, AccountTokenController::class] as $id)
    {
      yield $id => [$id];
    }
  }

  #[DataProvider('services')]
  public function testEachServiceIsBuiltAndExplicit(string $id): void
  {
    $definition = self::extension(true)->getDefinition($id);

    self::assertFalse($definition->isAutowired(), "The service {$id} is autowired.");
    self::assertFalse($definition->isAutoconfigured(), "The service {$id} is autoconfigured.");
    self::assertSame(AccountTokenController::class === $id, $definition->isPublic(), "The service {$id} is public or not.");
    self::assertInstanceOf($id, static::getContainer()->get($id));
  }

  public function testTheServicesAreTagged(): void
  {
    $container = self::extension(true);

    self::assertSame([[]], $container->getDefinition(AccessTokenAdmin::class)->getTag('austral.admin'));
    self::assertSame([['event' => AdminEvents::PAGE_RENDER, 'method' => 'onPageRender']], $container->getDefinition(AccountPageListener::class)->getTag('kernel.event_listener'));
    self::assertSame([[]], $container->getDefinition(AccountTokenController::class)->getTag('controller.service_arguments'));
  }

  public function testTheBridgeNeedsTheAdmin(): void
  {
    $container = self::extension(false);

    foreach (array_keys(iterator_to_array(self::services())) as $id)
    {
      self::assertFalse($container->hasDefinition($id), "The service {$id} is loaded without admin-bundle.");
    }
  }

  /**
   * extension
   * The services of the bundle as its extension loads them, with or without admin-bundle.
   *
   * @param bool $admin
   *
   * @return ContainerBuilder
   */
  private static function extension(bool $admin): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', $admin ? ['AustralAdminBundle' => 'Austral\AdminBundle\AustralAdminBundle'] : []);
    new AustralMcpExtension()->load([], $container);

    return $container;
  }
}
