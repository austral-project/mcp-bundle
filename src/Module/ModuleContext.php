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

use Austral\AdminBundle\Module\Module;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Module Context.
 *
 * An MCP module for one request: its definition, the module of the admin it is based on (with its Admin, its
 * entity manager and the rights of the user), the request of the MCP call and the texts given to the AI. Built by
 * ModuleToolFactory.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModuleContext
{
  /**
   * ModuleContext constructor
   *
   * @param McpModuleDefinition $definition
   * @param Module              $module      Module of the admin
   * @param Request             $request     Request of the MCP call
   * @param string              $label       Name of the module, translated (plural)
   * @param string              $description Description of the MCP module, translated, empty when none
   */
  public function __construct(
    private readonly McpModuleDefinition $definition,
    private readonly Module $module,
    private readonly Request $request,
    private readonly string $label,
    private readonly string $description,
  ) {
  }

  /**
   * getDefinition
   *
   * @return McpModuleDefinition
   */
  public function getDefinition(): McpModuleDefinition
  {
    return $this->definition;
  }

  /**
   * getModule
   *
   * @return Module
   */
  public function getModule(): Module
  {
    return $this->module;
  }

  /**
   * getRequest
   *
   * @return Request
   */
  public function getRequest(): Request
  {
    return $this->request;
  }

  /**
   * getLabel
   *
   * @return string
   */
  public function getLabel(): string
  {
    return $this->label;
  }

  /**
   * getDescription
   *
   * @return string
   */
  public function getDescription(): string
  {
    return $this->description;
  }

  /**
   * getToolName
   *
   * @param string $action
   *
   * @return string
   */
  public function getToolName(string $action): string
  {
    return $this->definition->getToolName($action);
  }
}
