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

namespace Austral\McpBundle\Tool;

use Mcp\Schema\Tool;

/**
 * Austral Registered Tool.
 *
 * A tool granted to the user of the request: its MCP definition and the closure that runs it. Built by
 * ToolRegistry, for one request.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RegisteredTool
{
  /**
   * RegisteredTool constructor
   *
   * @param Tool                                                          $definition
   * @param \Closure(array<string, mixed>): (array<string, mixed>|string) $handler
   */
  public function __construct(
    private readonly Tool $definition,
    private readonly \Closure $handler,
  ) {
  }

  /**
   * getName
   *
   * @return string
   */
  public function getName(): string
  {
    return $this->definition->name;
  }

  /**
   * getDefinition
   *
   * @return Tool
   */
  public function getDefinition(): Tool
  {
    return $this->definition;
  }

  /**
   * execute
   * Runs the closure of the tool, which throws McpToolException for an error the AI may read.
   *
   * @param array<string, mixed> $arguments Checked against the input schema
   *
   * @return array<string, mixed>|string
   */
  public function execute(array $arguments): array|string
  {
    return ($this->handler)($arguments);
  }
}
