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

/**
 * Austral Mcp Module Definition.
 *
 * A module of "austral_mcp.modules", normalized by McpModulePass: its name (prefix of its tools), the path of the
 * module of the admin it is based on, its actions (the actions of the providers it disables included) and the fields
 * left out. Immutable, no service.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpModuleDefinition
{
  /**
   * Generic action: the tool <module>_list (right "list" of the admin module).
   */
  public const string ACTION_LIST = 'list';

  /**
   * Generic action: the tool <module>_get (right "edit" of the admin module).
   */
  public const string ACTION_GET = 'get';

  /**
   * Generic action: the tool <module>_update (right "edit" of the admin module).
   */
  public const string ACTION_UPDATE = 'update';

  /**
   * Generic actions, in the order of the tools.
   */
  public const array ACTIONS = [self::ACTION_LIST, self::ACTION_GET, self::ACTION_UPDATE];

  /**
   * Names of the extra actions (configuration or McpModuleActionProviderInterface): a lowercase word, not a generic
   * action.
   */
  public const string EXTRA_ACTION_PATTERN = '/^[a-z][a-z0-9_-]*$/D';

  /**
   * McpModuleDefinition constructor
   *
   * @param string                $name            Name of the module, prefix of its tools
   * @param string                $adminModule     Path of the module of the admin
   * @param string|null           $description     What the module holds, for the AI
   * @param list<string>          $actions         Generic actions enabled (ACTIONS)
   * @param list<string>          $exclude         Fields of the form not exposed
   * @param array<string, string> $descriptions    Field => description for the AI
   * @param array<string, string> $extraActions    Name => service id of the action
   * @param list<string>          $disabledActions Actions of the providers disabled for the module (extra_actions: false)
   */
  public function __construct(
    private readonly string $name,
    private readonly string $adminModule,
    private readonly ?string $description = null,
    private readonly array $actions = self::ACTIONS,
    private readonly array $exclude = [],
    private readonly array $descriptions = [],
    private readonly array $extraActions = [],
    private readonly array $disabledActions = [],
  ) {
  }

  /**
   * fromArray
   *
   * @param array{name: string, admin_module: string, description?: string|null, actions?: list<string>, exclude?: list<string>, descriptions?: array<string, string>, extra_actions?: array<string, string>, disabled_actions?: list<string>} $definition Normalized by McpModulePass
   *
   * @return self
   */
  public static function fromArray(array $definition): self
  {
    return new self(
      $definition['name'],
      $definition['admin_module'],
      $definition['description'] ?? null,
      $definition['actions'] ?? self::ACTIONS,
      $definition['exclude'] ?? [],
      $definition['descriptions'] ?? [],
      $definition['extra_actions'] ?? [],
      $definition['disabled_actions'] ?? [],
    );
  }

  /**
   * getName
   *
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * getAdminModule
   *
   * @return string Path of the module of the admin
   */
  public function getAdminModule(): string
  {
    return $this->adminModule;
  }

  /**
   * getDescription
   *
   * @return string|null
   */
  public function getDescription(): ?string
  {
    return $this->description;
  }

  /**
   * getActions
   *
   * @return list<string> Generic actions enabled
   */
  public function getActions(): array
  {
    return $this->actions;
  }

  /**
   * hasAction
   *
   * @param string $action
   *
   * @return bool
   */
  public function hasAction(string $action): bool
  {
    return \in_array($action, $this->actions, true);
  }

  /**
   * isExcluded
   *
   * @param string $field
   *
   * @return bool
   */
  public function isExcluded(string $field): bool
  {
    return \in_array($field, $this->exclude, true);
  }

  /**
   * getFieldDescription
   *
   * @param string $field
   *
   * @return string|null Description given by "fields.descriptions"
   */
  public function getFieldDescription(string $field): ?string
  {
    return $this->descriptions[$field] ?? null;
  }

  /**
   * getExtraActions
   *
   * @return array<string, string> Name => service id
   */
  public function getExtraActions(): array
  {
    return $this->extraActions;
  }

  /**
   * isActionDisabled
   * Whether an action of a provider is disabled for the module ("extra_actions": {name: false}).
   *
   * @param string $action
   *
   * @return bool
   */
  public function isActionDisabled(string $action): bool
  {
    return \in_array($action, $this->disabledActions, true);
  }

  /**
   * getToolName
   *
   * @param string $action Generic action or name of an extra action
   *
   * @return string Name of the tool: <module>_<action>
   */
  public function getToolName(string $action): string
  {
    return self::toolName($this->name, $action);
  }

  /**
   * toolName
   *
   * @param string $module Name of the MCP module
   * @param string $action Generic action or name of an extra action
   *
   * @return string Name of the tool: <module>_<action>
   */
  public static function toolName(string $module, string $action): string
  {
    return "{$module}_{$action}";
  }
}
