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

namespace Austral\McpBundle\Tests\Fixtures\Tool;

use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Tool\McpToolInterface;

/**
 * Austral Stats Tool of the tests.
 *
 * A tool that is not based on a module: its name, role and result are given to the constructor, and it counts the
 * calls of getName() (the registry builds the tools at their first use only).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class StatsTool implements McpToolInterface
{
  /**
   * Calls of getName().
   *
   * @var int
   */
  public int $nameCalls = 0;

  /**
   * StatsTool constructor
   *
   * @param string                      $name
   * @param string                      $role
   * @param array<string, mixed>|string $result Result of execute(); "fail" throws a McpToolException, "crash" a RuntimeException
   */
  public function __construct(
    private readonly string $name = 'site_stats',
    private readonly string $role = 'ROLE_ADMIN_ACCESS',
    private readonly array|string $result = ['visits' => 42],
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    ++$this->nameCalls;

    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'Statistics of the site.';
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    return ['type' => 'object', 'properties' => ['day' => ['type' => 'string']], 'additionalProperties' => false];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredRole(): string
  {
    return $this->role;
  }

  /**
   * {@inheritDoc}
   *
   * @throws McpToolException  when the result is "fail"
   * @throws \RuntimeException when the result is "crash"
   */
  public function execute(array $arguments): array|string
  {
    return match ($this->result)
    {
      'fail' => throw new McpToolException('mcp.errors.not_found', ['%id%' => 'day']),
      'crash' => throw new \RuntimeException('Secret internal details.'),
      default => $this->result,
    };
  }
}
