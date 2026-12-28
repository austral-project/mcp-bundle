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

use Austral\AdminBundle\Module\Module;
use Austral\McpBundle\Exception\McpToolException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Mcp Module Action Interface.
 *
 * An extra action of an MCP module ("extra_actions" of austral_mcp.modules, or given by a
 * McpModuleActionProviderInterface), exposed as the tool <module>_<name>. It is listed and run only when the action
 * of the admin module it needs is granted to the user (Module::isGranted(), the same rights as the admin). It needs
 * the scope mcp:write of an OAuth token, unless it implements McpReadOnlyModuleActionInterface.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface McpModuleActionInterface
{
  /**
   * getDescription
   * What the action does and when to use it, for the AI.
   *
   * @return string
   */
  public function getDescription(): string;

  /**
   * getInputSchema
   * JSON Schema of the arguments, an object.
   *
   * @return array<string, mixed>
   */
  public function getInputSchema(): array;

  /**
   * getRequiredAction
   * Action of the admin module the user must be granted (ModuleAction constant or extra action of the module).
   *
   * @return string
   */
  public function getRequiredAction(): string;

  /**
   * execute
   * Runs the action with arguments checked against the input schema. Read the entities with the queries of the
   * module (EntityQuery of admin-bundle) to keep its restrictions.
   *
   * @param Module               $module    Module of the admin, its rights already checked
   * @param Request              $request   Request of the MCP call
   * @param array<string, mixed> $arguments
   *
   * @return array<string, mixed>|string
   *
   * @throws McpToolException
   */
  public function execute(Module $module, Request $request, array $arguments): array|string;
}
