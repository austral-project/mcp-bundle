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
 * Austral Mcp Module Registry.
 *
 * The modules of "austral_mcp.modules", checked and normalized by McpModulePass at the compilation of the
 * container. Nothing is evaluated here: no service, no right.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpModuleRegistry
{
  /**
   * @var array<string, McpModuleDefinition>|null
   */
  private ?array $definitions = null;

  /**
   * McpModuleRegistry constructor
   *
   * @param array<string, array{name: string, admin_module: string, description?: string|null, actions?: list<string>, exclude?: list<string>, descriptions?: array<string, string>, extra_actions?: array<string, string>, disabled_actions?: list<string>}> $rawDefinitions Normalized definitions by name, in configuration order
   */
  public function __construct(private readonly array $rawDefinitions = [])
  {
  }

  /**
   * all
   *
   * @return array<string, McpModuleDefinition> By name, in configuration order
   */
  public function all(): array
  {
    if (null === $this->definitions)
    {
      $this->definitions = [];
      foreach ($this->rawDefinitions as $name => $definition)
      {
        $this->definitions[(string) $name] = McpModuleDefinition::fromArray($definition);
      }
    }

    return $this->definitions;
  }
}
