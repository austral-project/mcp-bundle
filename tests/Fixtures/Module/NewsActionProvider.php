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

namespace Austral\McpBundle\Tests\Fixtures\Module;

use Austral\McpBundle\Module\Action\McpModuleActionProviderInterface;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Tests\Fixtures\Entity\News;

/**
 * Austral News Action Provider of the tests.
 *
 * A provider of the application: the action "summary" on the MCP modules of the news (tagged by the
 * autoconfiguration of the bundle), refused by the module "news-reader".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class NewsActionProvider implements McpModuleActionProviderInterface
{
  /**
   * MCP module whose summary is refused by the action (forModule()).
   */
  public const string REFUSED_MODULE = 'news-reader';

  /**
   * NewsActionProvider constructor
   *
   * @param ModuleEntities $entities
   */
  public function __construct(private readonly ModuleEntities $entities)
  {
  }

  /**
   * {@inheritDoc}
   */
  public function getActions(McpModuleDefinition $definition, string $entityClass): array
  {
    return is_a($entityClass, News::class, true) ? ['summary' => new SummaryAction($this->entities, self::REFUSED_MODULE !== $definition->getName())] : [];
  }
}
