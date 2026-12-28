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
 * Austral Morphing Action Provider of the tests.
 *
 * A provider that gives the action "morph" (MorphingAction) to every module: forModule() changes its class, an error.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class MorphingActionProvider implements McpModuleActionProviderInterface
{
  /**
   * {@inheritDoc}
   */
  public function getActions(McpModuleDefinition $definition, string $entityClass): array
  {
    return ['morph' => new MorphingAction()];
  }
}
