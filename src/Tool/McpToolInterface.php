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

use Austral\McpBundle\Exception\McpToolException;

/**
 * Austral Mcp Tool Interface.
 *
 * A tool of the MCP server that is not based on a module of the admin. Declare the service with the tag
 * "austral.mcp.tool" (automatic for the services of the application implementing this interface). The tool is
 * listed and run only for a user granted its role.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface McpToolInterface
{
  /**
   * getName
   * Name of the tool, unique on the server: letters, digits, "_" and "-".
   *
   * @return string
   */
  public function getName(): string;

  /**
   * getDescription
   * What the tool does and when to use it, for the AI: the quality of the answers depends on it.
   *
   * @return string
   */
  public function getDescription(): string;

  /**
   * getInputSchema
   * JSON Schema of the arguments, an object: ['type' => 'object', 'properties' => [...], 'required' => [...]].
   *
   * @return array<string, mixed>
   */
  public function getInputSchema(): array;

  /**
   * getRequiredRole
   * Role (or attribute of a voter) the user needs to see and run the tool.
   *
   * @return string
   */
  public function getRequiredRole(): string;

  /**
   * execute
   * Runs the tool with arguments checked against the input schema. A McpToolException is sent to the AI as the
   * error of the tool, its message translated; any other exception as an internal error, without its details.
   *
   * @param array<string, mixed> $arguments
   *
   * @return array<string, mixed>|string Result for the AI: an object (array with string keys) or a text
   *
   * @throws McpToolException
   */
  public function execute(array $arguments): array|string;
}
