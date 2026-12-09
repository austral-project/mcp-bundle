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
use Austral\McpBundle\Module\Action\UpdateAction;
use Austral\McpBundle\Tool\RegisteredTool;
use Austral\McpBundle\Translation\McpTranslator;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Mcp\Schema\Tool;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Module Tool Factory.
 *
 * The tools of an MCP module for the user of the request: <module>_list, <module>_get, <module>_update and the
 * extra actions, each one only when the action of the admin module it needs is granted (Module::isGranted(), the
 * same roles and voters as the admin), and never without ROLE_ADMIN_ACCESS.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModuleToolFactory
{
  /**
   * ModuleToolFactory constructor
   *
   * @param ModuleFactory                 $moduleFactory
   * @param ListAction                    $listAction
   * @param GetAction                     $getAction
   * @param UpdateAction                  $updateAction
   * @param ContainerInterface            $extraActions         Extra actions by service id
   * @param RequestStack                  $requestStack
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param McpTranslator                 $translator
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
  ) {
  }

  /**
   * names
   * Names of the tools of a module, without evaluating anything.
   *
   * @param McpModuleDefinition $definition
   *
   * @return array<string, string> Tool name => action
   */
  public function names(McpModuleDefinition $definition): array
  {
    $names = [];
    foreach ([...$definition->getActions(), ...array_keys($definition->getExtraActions())] as $action)
    {
      $names[$definition->getToolName($action)] = $action;
    }

    return $names;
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
      default => $this->extraAction($context, $action),
    };
  }

  /**
   * extraAction
   *
   * @param ModuleContext $context
   * @param string        $name
   *
   * @return RegisteredTool|null
   *
   * @throws \LogicException when the service does not implement McpModuleActionInterface
   */
  private function extraAction(ModuleContext $context, string $name): ?RegisteredTool
  {
    $id = $context->getDefinition()->getExtraActions()[$name] ?? null;
    if (null === $id)
    {
      return null;
    }
    $action = $this->extraActions->get($id);
    if (!$action instanceof McpModuleActionInterface)
    {
      throw new \LogicException(\sprintf('The extra action "%s" of the MCP module "%s" must implement %s.', $name, $context->getDefinition()->getName(), McpModuleActionInterface::class));
    }
    if (!$context->getModule()->isGranted($action->getRequiredAction()))
    {
      return null;
    }
    $definition = new Tool(
      $context->getToolName($name),
      null,
      $action->getInputSchema(),
      trim($action->getDescription().' '.$context->getDescription()),
      null,
    );

    return new RegisteredTool($definition, static fn (array $arguments): array|string => $action->execute($context->getModule(), $context->getRequest(), $arguments));
  }
}
