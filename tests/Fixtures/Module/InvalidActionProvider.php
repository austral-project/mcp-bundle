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
 * Austral Invalid Action Provider of the tests.
 *
 * A provider that gives an action named as a generic action: an error.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class InvalidActionProvider implements McpModuleActionProviderInterface
{
  /**
   * {@inheritDoc}
   */
  public function getActions(McpModuleDefinition $definition, string $entityClass): array
  {
    return ['get' => new PublishAction()];
  }
}
