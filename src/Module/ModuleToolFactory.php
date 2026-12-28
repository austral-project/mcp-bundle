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

namespace Austral\McpBundle\Module;

use Austral\AdminBundle\Module\ModuleFactory;
use Austral\McpBundle\Module\Action\GetAction;
use Austral\McpBundle\Module\Action\ListAction;
use Austral\McpBundle\Module\Action\McpModuleActionInterface;
use Austral\McpBundle\Module\Action\McpModuleActionProviderInterface;
use Austral\McpBundle\Module\Action\McpModuleAwareActionInterface;
use Austral\McpBundle\Module\Action\McpReadOnlyModuleActionInterface;
use Austral\McpBundle\Module\Action\UpdateAction;
use Austral\McpBundle\Tool\RegisteredTool;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Module Tool Factory.
 *
 * The tools of an MCP module for the user of the request: <module>_list, <module>_get, <module>_update and the
 * extra actions, each one only when the action of the admin module it needs is granted (Module::isGranted(), the
 * same roles and voters as the admin), and never without ROLE_ADMIN_ACCESS.
 *
 * The extra actions are those of the configuration ("extra_actions"), then those given by the providers
 * (McpModuleActionProviderInterface) from the class of the entities of the module: asked once per module for the
 * request, forgotten by reset() (kernel.reset). An action of the configuration has priority over an action of a
 * provider with the same name; "extra_actions": {name: false} disables an action of a provider for the module.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModuleToolFactory implements ResetInterface
{
  /**
   * Actions given by the providers to each MCP module, by name of module, once asked.
   *
   * @var array<string, array<string, McpModuleActionInterface>>
   */
  private array $provided = [];

  /**
   * ModuleToolFactory constructor
   *
   * @param ModuleFactory                              $moduleFactory
   * @param ListAction                                 $listAction
   * @param GetAction                                  $getAction
   * @param UpdateAction                               $updateAction
   * @param ContainerInterface                         $extraActions         Extra actions of the configuration by service id
   * @param RequestStack                               $requestStack
   * @param AuthorizationCheckerInterface              $authorizationChecker
   * @param McpTranslator                              $translator
   * @param iterable<McpModuleActionProviderInterface> $providers            Services tagged austral.mcp.module_action_provider
   */
  public function __construct(
    private readonly ModuleFactory $moduleFactory,
    private readonly ListAction $listAction,
    private readonly GetAction $getAction,
    private readonly UpdateAction $updateAction,
    private readonly ContainerInterface $extraActions,
    private readonly RequestStack $requestStack,
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly McpTranslator $translator,
    private readonly iterable $providers = [],
  ) {
  }

  /**
   * names
   * Names of the tools of a module, without evaluating any right: the generic actions, the extra actions of the
   * configuration, then the actions of the providers.
   *
   * @param McpModuleDefinition $definition
   *
   * @return array<string, string> Tool name => action
   */
  public function names(McpModuleDefinition $definition): array
  {
    $names = [];
    foreach ([...$definition->getActions(), ...array_keys($definition->getExtraActions()), ...array_keys($this->provided($definition))] as $action)
    {
      $names[$definition->getToolName((string) $action)] = (string) $action;
    }

    return $names;
  }

  /**
   * isReadOnly
   * Whether an action of a module only reads (scope mcp:read): <module>_list, <module>_get and the extra actions
   * implementing McpReadOnlyModuleActionInterface.
   *
   * @param McpModuleDefinition $definition
   * @param string              $action     Generic action or name of an extra action
   *
   * @return bool
   */
  public function isReadOnly(McpModuleDefinition $definition, string $action): bool
  {
    if (\in_array($action, McpModuleDefinition::ACTIONS, true))
    {
      return McpModuleDefinition::ACTION_UPDATE !== $action;
    }

    return $this->extraAction($definition, $action) instanceof McpReadOnlyModuleActionInterface;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->provided = [];
  }

  /**
   * context
   * The MCP module for the request, built once per module by ToolRegistry: the module of the admin, the request
   * and the texts of the module.
   *
   * @param McpModuleDefinition $definition
   *
   * @return ModuleContext|null Null when the user cannot access the admin
   *
   * @throws \LogicException outside of a request
   */
  public function context(McpModuleDefinition $definition): ?ModuleContext
  {
    if (!$this->authorizationChecker->isGranted(UserInterface::ROLE_ADMIN_ACCESS))
    {
      return null;
    }
    $request = $this->requestStack->getCurrentRequest() ?? throw new \LogicException('The tools of the MCP modules need the request of the MCP call.');
    $module = $this->moduleFactory->create($definition->getAdminModule());
    $label = $this->translator->trans("pages.names.{$module->getDefinition()->getTranslationKey()}.plural");
    $description = null !== $definition->getDescription() ? $this->translator->trans($definition->getDescription()) : '';

    return new ModuleContext($definition, $module, $request, $label, $description);
  }

  /**
   * create
   *
   * @param ModuleContext $context
   * @param string        $action  Generic action or name of an extra action
   *
   * @return RegisteredTool|null Null when the action is not granted to the user
   */
  public function create(ModuleContext $context, string $action): ?RegisteredTool
  {
    $definition = $context->getDefinition();

    return match ($action)
    {
      McpModuleDefinition::ACTION_LIST => $definition->hasAction($action) ? $this->listAction->create($context) : null,
      McpModuleDefinition::ACTION_GET => $definition->hasAction($action) ? $this->getAction->create($context) : null,
      McpModuleDefinition::ACTION_UPDATE => $definition->hasAction($action) ? $this->updateAction->create($context) : null,
      default => $this->extraTool($context, $action),
    };
  }

  /**
   * extraTool
   * The tool of an extra action, when its right is granted and the module has something for it
   * (McpModuleAwareActionInterface::forModule()).
   *
   * @param ModuleContext $context
   * @param string        $name
   *
   * @return RegisteredTool|null
   *
   * @throws \LogicException when forModule() gives an action of another class
   */
  private function extraTool(ModuleContext $context, string $name): ?RegisteredTool
  {
    $action = $this->extraAction($context->getDefinition(), $name);
    if (null === $action || !$context->getModule()->isGranted($action->getRequiredAction()))
    {
      return null;
    }
    if ($action instanceof McpModuleAwareActionInterface)
    {
      $bound = $action->forModule($context);
      if (null === $bound)
      {
        return null;
      }
      if ($bound::class !== $action::class)
      {
        // The scope of the tool (read only or not) was decided on the action of the index
        throw new \LogicException(\sprintf('The action "%s" of the MCP module "%s" (%s) gives an action of another class (%s) for the module: forModule() must keep its class.', $name, $context->getDefinition()->getName(), $action::class, $bound::class));
      }
      $action = $bound;
    }
    $definition = new Tool(
      $context->getToolName($name),
      null,
      $action->getInputSchema(),
      trim($action->getDescription().' '.$context->getDescription()),
      $action instanceof McpReadOnlyModuleActionInterface ? new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false) : null,
    );

    return new RegisteredTool($definition, static fn (array $arguments): array|string => $action->execute($context->getModule(), $context->getRequest(), $arguments));
  }

  /**
   * extraAction
   * An extra action of a module: of the configuration, else of a provider.
   *
   * @param McpModuleDefinition $definition
   * @param string              $name
   *
   * @return McpModuleActionInterface|null Null when the module has no extra action with this name
   *
   * @throws \LogicException when the service of the configuration does not implement McpModuleActionInterface
   */
  private function extraAction(McpModuleDefinition $definition, string $name): ?McpModuleActionInterface
  {
    $id = $definition->getExtraActions()[$name] ?? null;
    if (null === $id)
    {
      return $this->provided($definition)[$name] ?? null;
    }
    $action = $this->extraActions->get($id);
    if (!$action instanceof McpModuleActionInterface)
    {
      throw new \LogicException(\sprintf('The extra action "%s" of the MCP module "%s" must implement %s.', $name, $definition->getName(), McpModuleActionInterface::class));
    }

    return $action;
  }

  /**
   * provided
   * The actions given to a module by the providers, from the class of its entities (asked once per module for the
   * request), less those named as an extra action of the configuration.
   *
   * @param McpModuleDefinition $definition
   *
   * @return array<string, McpModuleActionInterface> Name => action
   *
   * @throws \LogicException when an action has an invalid name, or two providers give the same name to the module
   */
  private function provided(McpModuleDefinition $definition): array
  {
    $module = $definition->getName();
    if (isset($this->provided[$module]))
    {
      return $this->provided[$module];
    }
    $registry = $this->moduleFactory->getRegistry();
    $entityClass = $registry->has($definition->getAdminModule()) ? $registry->get($definition->getAdminModule())->getEntityClass() : null;
    if (null === $entityClass)
    {
      return $this->provided[$module] = [];
    }
    $actions = [];
    $providers = [];
    foreach ($this->providers as $provider)
    {
      foreach ($provider->getActions($definition, $entityClass) as $name => $action)
      {
        $name = (string) $name;
        if (1 !== preg_match(McpModuleDefinition::EXTRA_ACTION_PATTERN, $name) || \in_array($name, McpModuleDefinition::ACTIONS, true) || !ToolRegistry::isValidName($definition->getToolName($name)))
        {
          throw new \LogicException(\sprintf('The action "%s" given by %s to the MCP module "%s" is not a valid name (lowercase letters, digits, "_", "-"; not %s; a tool name of %d characters at most).', $name, $provider::class, $module, implode(', ', McpModuleDefinition::ACTIONS), ToolRegistry::NAME_MAX_LENGTH));
        }
        if (isset($definition->getExtraActions()[$name]) || $definition->isActionDisabled($name))
        {
          // The extra action of the configuration has priority; "extra_actions": {name: false} disables the action
          continue;
        }
        if (isset($providers[$name]))
        {
          throw new \LogicException(\sprintf('The providers %s and %s both give an action "%s" to the MCP module "%s".', $providers[$name], $provider::class, $name, $module));
        }
        $providers[$name] = $provider::class;
        $actions[$name] = $action;
      }
    }

    return $this->provided[$module] = $actions;
  }
}
