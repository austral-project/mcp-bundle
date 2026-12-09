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
use Austral\Contracts\Translate\TranslateMasterInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Module Context.
 *
 * An MCP module for one request: its definition, the module of the admin it is based on (with its Admin, its
 * entity manager and the rights of the user), the request of the MCP call and the texts given to the AI. Built by
 * ModuleToolFactory. For a module whose entity is translated, an action works on a copy for the language of the
 * call (withLanguage()): the module of the admin is given this language, FormPage::createForm() applies it to the
 * entity.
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
   * @param string|null         $language    Language of the content of the call, null when none is chosen
   */
  public function __construct(
    private readonly McpModuleDefinition $definition,
    private readonly Module $module,
    private readonly Request $request,
    private readonly string $label,
    private readonly string $description,
    private readonly ?string $language = null,
  ) {
  }

  /**
   * withLanguage
   * A copy of the context for a language of the content: the module of the admin gets this language
   * (Module::withLanguage()), so FormPage::createForm() sets it as the current language of a translated entity.
   *
   * @param string $language
   *
   * @return self
   */
  public function withLanguage(string $language): self
  {
    return new self($this->definition, $this->module->withLanguage($language), $this->request, $this->label, $this->description, $language);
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
   * getLanguage
   *
   * @return string|null Language of the content of the call, null when none is chosen
   */
  public function getLanguage(): ?string
  {
    return $this->language;
  }

  /**
   * isTranslated
   * True when the entity of the module of the admin is translated (TranslateMasterInterface of austral/contracts,
   * implemented by EntityTranslateMasterTrait of entity-translate-bundle).
   *
   * @return bool
   */
  public function isTranslated(): bool
  {
    $class = $this->module->getEntityClass();

    return null !== $class && is_a($class, TranslateMasterInterface::class, true);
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
