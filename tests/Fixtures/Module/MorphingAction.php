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

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\McpBundle\Module\Action\McpModuleActionInterface;
use Austral\McpBundle\Module\Action\McpModuleAwareActionInterface;
use Austral\McpBundle\Module\Action\McpReadOnlyModuleActionInterface;
use Austral\McpBundle\Module\ModuleContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Morphing Action of the tests.
 *
 * A read-only action whose forModule() gives an action of another class (PublishAction, which changes the content):
 * an error, the scope of its tool was decided on this class.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class MorphingAction implements McpReadOnlyModuleActionInterface, McpModuleAwareActionInterface
{
  /**
   * {@inheritDoc}
   */
  public function forModule(ModuleContext $context): McpModuleActionInterface
  {
    return new PublishAction();
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'Reads a news.';
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    return ['type' => 'object', 'properties' => new \stdClass()];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredAction(): string
  {
    return ModuleAction::LIST;
  }

  /**
   * {@inheritDoc}
   */
  public function execute(Module $module, Request $request, array $arguments): string
  {
    return 'read';
  }
}
