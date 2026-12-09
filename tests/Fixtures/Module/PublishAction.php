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
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Publish Action of the tests.
 *
 * Extra action "publish" of the MCP module "news" of the test application.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PublishAction implements McpModuleActionInterface
{
  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'Publishes a news.';
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    return ['type' => 'object', 'properties' => ['id' => ['type' => 'string']], 'required' => ['id']];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredAction(): string
  {
    return ModuleAction::EDIT;
  }

  /**
   * {@inheritDoc}
   */
  public function execute(Module $module, Request $request, array $arguments): string
  {
    return 'published '.(\is_string($arguments['id'] ?? null) ? $arguments['id'] : '');
  }
}
