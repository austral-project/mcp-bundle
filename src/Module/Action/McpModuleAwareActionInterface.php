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

namespace Austral\McpBundle\Module\Action;

use Austral\McpBundle\Module\ModuleContext;

/**
 * Austral Mcp Module Aware Action Interface.
 *
 * An extra action whose tool depends on the MCP module: its arguments or its description are read from the module (the
 * fields of its form, the fields excluded by its definition, for example), or the module has nothing for it.
 * ModuleToolFactory asks it once the right of the action is checked, when the tool is built (never when the tools are
 * indexed).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface McpModuleAwareActionInterface extends McpModuleActionInterface
{
  /**
   * forModule
   * The action for an MCP module of the request: itself, or a copy that knows the module (its input schema, its
   * description). Keep the same class: the scope of the tool is read on the action of the index (read only or not);
   * another class is an error (\LogicException).
   *
   * @param ModuleContext $context The MCP module (its definition, its module of the admin, the request, its texts), the
   *                               right of the action already checked
   *
   * @return McpModuleActionInterface|null Null when the module has nothing for the action: no tool
   */
  public function forModule(ModuleContext $context): ?McpModuleActionInterface;
}
