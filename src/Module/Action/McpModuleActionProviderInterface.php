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

use Austral\McpBundle\Module\McpModuleDefinition;

/**
 * Austral Mcp Module Action Provider Interface.
 *
 * Gives extra actions to the MCP modules from the class of their entities, without configuration: a bundle exposes
 * its own tools on every module whose entities it knows. Declare the service with the tag
 * "austral.mcp.module_action_provider" (automatic for the services of the application implementing this interface).
 *
 * The actions are asked when the tools of a request are indexed (ModuleToolFactory::names()), before any right is
 * checked and without request: decide on the definition of the module and the class of its entities only, never
 * read the database here. An action implementing McpModuleAwareActionInterface can still refuse a module of the
 * request (forModule()). The extra actions of the configuration ("extra_actions" of austral_mcp.modules) have
 * priority: a provider action with the same name is ignored, and false disables it for the module; two providers that
 * give the same name to a module are an error.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface McpModuleActionProviderInterface
{
  /**
   * getActions
   * The actions given to an MCP module, by name: the tool <module>_<name>. A name is a lowercase word
   * (McpModuleDefinition::EXTRA_ACTION_PATTERN), never a generic action (list, get, update).
   *
   * @param McpModuleDefinition $definition
   * @param class-string        $entityClass Class of the entities of the module of the admin
   *
   * @return array<string, McpModuleActionInterface> Name => action
   */
  public function getActions(McpModuleDefinition $definition, string $entityClass): array;
}
