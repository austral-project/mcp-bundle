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

namespace Austral\McpBundle\DependencyInjection\Compiler;

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\McpBundle\DependencyInjection\AustralMcpExtension;
use Austral\McpBundle\Module\Action\McpModuleActionInterface;
use Austral\McpBundle\Module\Action\McpModuleActionProviderInterface;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Module\McpModuleRegistry;
use Austral\McpBundle\Module\ModuleToolFactory;
use Austral\McpBundle\Tool\McpToolInterface;
use Austral\McpBundle\Tool\ToolRegistry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Austral Mcp Module Pass.
 *
 * Reads "austral_mcp.modules" once, at the compilation of the container, after ModuleRegistryPass of admin-bundle
 * (the modules of the admin are known): each MCP module must reference an existing module of entities of the
 * admin ("admin_module", its path), its extra actions must be services or classes implementing
 * McpModuleActionInterface (or false, to disable an action of a provider for the module), the names of their tools must be valid and unique, and the services tagged
 * "austral.mcp.tool" must implement McpToolInterface, those tagged "austral.mcp.module_action_provider"
 * McpModuleActionProviderInterface. A mistake in the configuration fails here, not on a request.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpModulePass implements CompilerPassInterface
{
  /**
   * Priority of the pass (before optimization): after ModuleRegistryPass (0).
   */
  public const int PRIORITY = -10;

  /**
   * {@inheritDoc}
   *
   * @throws InvalidArgumentException when two MCP modules give the same tool name or a tool is not valid
   */
  public function process(ContainerBuilder $container): void
  {
    if (!$container->hasDefinition(McpModuleRegistry::class))
    {
      return;
    }
    $modules = $container->hasParameter(AustralMcpExtension::PARAMETER_MODULES) ? $container->getParameter(AustralMcpExtension::PARAMETER_MODULES) : [];
    $container->getParameterBag()->remove(AustralMcpExtension::PARAMETER_MODULES);
    $adminModules = $container->hasDefinition(ModuleRegistry::class) ? ($container->getDefinition(ModuleRegistry::class)->getArguments()['$rawDefinitions'] ?? []) : [];
    $adminModules = \is_array($adminModules) ? $adminModules : [];

    $definitions = [];
    $extraActions = [];
    $toolNames = [];
    foreach (\is_array($modules) ? $modules : [] as $name => $module)
    {
      $name = (string) $name;
      if (!\is_array($module))
      {
        continue;
      }
      $definitions[$name] = $this->definition($container, $name, $module, $adminModules, $extraActions);
      foreach ([...$definitions[$name]['actions'], ...array_keys($definitions[$name]['extra_actions'])] as $action)
      {
        $toolName = McpModuleDefinition::toolName($name, $action);
        if (isset($toolNames[$toolName]))
        {
          throw new InvalidArgumentException(\sprintf('The MCP modules "%s" and "%s" both give a tool named "%s": rename a module or an extra action.', $toolNames[$toolName], $name, $toolName));
        }
        $toolNames[$toolName] = $name;
      }
    }

    foreach ([AustralMcpExtension::TAG_TOOL => McpToolInterface::class, AustralMcpExtension::TAG_MODULE_ACTION_PROVIDER => McpModuleActionProviderInterface::class] as $tag => $interface)
    {
      foreach (array_keys($container->findTaggedServiceIds($tag)) as $id)
      {
        $class = $this->serviceClass($container, (string) $id);
        if (!is_a($class, $interface, true))
        {
          throw new InvalidArgumentException(\sprintf('The service "%s" tagged "%s" must implement %s.', $id, $tag, $interface));
        }
      }
    }

    $container->getDefinition(McpModuleRegistry::class)->setArgument('$rawDefinitions', $definitions);
    if ($container->hasDefinition(ModuleToolFactory::class))
    {
      $container->getDefinition(ModuleToolFactory::class)->setArgument('$extraActions', ServiceLocatorTagPass::register($container, $extraActions));
    }
  }

  /**
   * definition
   * Normalized definition of an MCP module.
   *
   * @param ContainerBuilder         $container
   * @param string                   $name
   * @param array<array-key, mixed>  $module
   * @param array<array-key, mixed>  $adminModules Definitions of the modules of the admin, by path
   * @param array<string, Reference> $extraActions References of the extra actions, by service id
   *
   * @return array{name: string, admin_module: string, description: string|null, actions: list<string>, exclude: list<string>, descriptions: array<string, string>, extra_actions: array<string, string>, disabled_actions: list<string>}
   *
   * @throws InvalidArgumentException when the admin module or the name of a tool is not valid
   */
  private function definition(ContainerBuilder $container, string $name, array $module, array $adminModules, array &$extraActions): array
  {
    $path = trim(\is_string($module['admin_module'] ?? null) ? $module['admin_module'] : '', '/');
    $admin = $adminModules[$path] ?? null;
    if (!\is_array($admin))
    {
      throw new InvalidArgumentException(\sprintf('The MCP module "%s" references the admin module "%s", which does not exist.', $name, $path));
    }
    if (null === ($admin['entity_manager'] ?? null) || null === ($admin['admin'] ?? null))
    {
      throw new InvalidArgumentException(\sprintf('The MCP module "%s" references the admin module "%s", which is not a module of entities (an Admin class and an entity manager).', $name, $path));
    }
    if ([] !== ($admin['variant_providers'] ?? []))
    {
      throw new InvalidArgumentException(\sprintf('The MCP module "%s" references the admin module "%s", whose variants are not supported by the MCP server.', $name, $path));
    }

    $actions = $this->actions($module);
    $extras = $this->extraActions($container, $name, $module, $extraActions);
    foreach ([...$actions, ...array_keys($extras)] as $action)
    {
      $toolName = McpModuleDefinition::toolName($name, $action);
      if (!ToolRegistry::isValidName($toolName))
      {
        $message = \strlen($toolName) > ToolRegistry::NAME_MAX_LENGTH
          ? \sprintf('The name of the tool "%s" is longer than %d characters: give a shorter name to the MCP module.', $toolName, ToolRegistry::NAME_MAX_LENGTH)
          : \sprintf('The name of the tool "%s" must contain only letters, digits, "_" and "-", from a letter or a digit.', $toolName);

        throw new InvalidArgumentException($message);
      }
    }
    $fields = \is_array($module['fields'] ?? null) ? $module['fields'] : [];

    return [
      'name' => $name,
      'admin_module' => $path,
      'description' => \is_string($module['description'] ?? null) && '' !== $module['description'] ? $module['description'] : null,
      'actions' => $actions,
      'exclude' => array_values(array_unique(array_map('strval', \is_array($fields['exclude'] ?? null) ? $fields['exclude'] : []))),
      'descriptions' => array_map('strval', \is_array($fields['descriptions'] ?? null) ? $fields['descriptions'] : []),
      'extra_actions' => $extras,
      'disabled_actions' => $this->disabledActions($module),
    ];
  }

  /**
   * actions
   * Generic actions enabled by the module ("actions", all of them by default).
   *
   * @param array<array-key, mixed> $module
   *
   * @return list<string>
   */
  private function actions(array $module): array
  {
    $actions = \is_array($module['actions'] ?? null) ? $module['actions'] : [];

    return array_values(array_filter(McpModuleDefinition::ACTIONS, static fn (string $action): bool => (bool) ($actions[$action] ?? true)));
  }

  /**
   * extraActions
   * Extra actions of the module, checked and registered.
   *
   * @param ContainerBuilder         $container
   * @param string                   $name         Name of the MCP module
   * @param array<array-key, mixed>  $module
   * @param array<string, Reference> $extraActions References of the extra actions of all the modules, by service id
   *
   * @return array<string, string> Name => service id, the actions disabled (false) aside
   *
   * @throws InvalidArgumentException when the name of an extra action is not valid
   */
  private function extraActions(ContainerBuilder $container, string $name, array $module, array &$extraActions): array
  {
    $extras = [];
    foreach (\is_array($module['extra_actions'] ?? null) ? $module['extra_actions'] : [] as $action => $id)
    {
      $action = (string) $action;
      if (1 !== preg_match(McpModuleDefinition::EXTRA_ACTION_PATTERN, $action) || \in_array($action, McpModuleDefinition::ACTIONS, true))
      {
        throw new InvalidArgumentException(\sprintf('The extra action "%s" of the MCP module "%s" is not a valid name (lowercase letters, digits, "_", "-"; not %s).', $action, $name, implode(', ', McpModuleDefinition::ACTIONS)));
      }
      if (false === $id)
      {
        // An action of a provider disabled for this module (disabledActions())
        continue;
      }
      $id = \is_string($id) ? $id : '';
      $this->registerExtraAction($container, $name, $action, $id);
      $extras[$action] = $id;
      $extraActions[$id] = new Reference($id);
    }

    return $extras;
  }

  /**
   * disabledActions
   * The actions of the providers (McpModuleActionProviderInterface) disabled for the module: the extra actions set to
   * false (their names are checked by extraActions()).
   *
   * @param array<array-key, mixed> $module
   *
   * @return list<string>
   */
  private function disabledActions(array $module): array
  {
    $disabled = [];
    foreach (\is_array($module['extra_actions'] ?? null) ? $module['extra_actions'] : [] as $action => $id)
    {
      if (false === $id)
      {
        $disabled[] = (string) $action;
      }
    }

    return $disabled;
  }

  /**
   * registerExtraAction
   * An extra action is a service; a class that is not a service is registered (without arguments).
   *
   * @param ContainerBuilder $container
   * @param string           $module
   * @param string           $action
   * @param string           $id
   *
   * @return void
   *
   * @throws InvalidArgumentException when the action is neither a service nor a class, or does not implement McpModuleActionInterface
   */
  private function registerExtraAction(ContainerBuilder $container, string $module, string $action, string $id): void
  {
    if (!$container->has($id))
    {
      if ('' === $id || !class_exists($id))
      {
        throw new InvalidArgumentException(\sprintf('The extra action "%s" of the MCP module "%s" ("%s") is neither a service nor a class.', $action, $module, $id));
      }
      $container->setDefinition($id, new Definition($id));
    }
    if (!is_a($this->serviceClass($container, $id), McpModuleActionInterface::class, true))
    {
      throw new InvalidArgumentException(\sprintf('The extra action "%s" of the MCP module "%s" ("%s") must implement %s.', $action, $module, $id, McpModuleActionInterface::class));
    }
  }

  /**
   * serviceClass
   *
   * @param ContainerBuilder $container
   * @param string           $id
   *
   * @return class-string
   *
   * @throws InvalidArgumentException when the class of the service cannot be found
   */
  private function serviceClass(ContainerBuilder $container, string $id): string
  {
    $class = $container->getParameterBag()->resolveValue($container->findDefinition($id)->getClass() ?? $id);
    if (!\is_string($class) || !class_exists($class))
    {
      throw new InvalidArgumentException(\sprintf('The class of the service "%s" cannot be found.', $id));
    }

    return $class;
  }
}
