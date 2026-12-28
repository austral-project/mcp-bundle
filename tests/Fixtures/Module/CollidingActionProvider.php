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

/**
 * Austral Colliding Action Provider of the tests.
 *
 * A provider that gives the action "reader_list" to every module: the tool "news_reader_list" of the module "news" is
 * also the tool "list" of a module "news_reader", an error.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CollidingActionProvider implements McpModuleActionProviderInterface
{
  /**
   * {@inheritDoc}
   */
  public function getActions(McpModuleDefinition $definition, string $entityClass): array
  {
    return ['reader_list' => new PublishAction()];
  }
}
