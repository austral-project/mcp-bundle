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

/**
 * Austral Competing Action Provider of the tests.
 *
 * A provider that gives the action "publish" to every module: the extra action "publish" of the configuration of
 * the MCP module "news" has priority.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CompetingActionProvider implements McpModuleActionProviderInterface
{
  /**
   * CompetingActionProvider constructor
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
    return ['publish' => new SummaryAction($this->entities)];
  }
}
