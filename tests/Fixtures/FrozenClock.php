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

namespace Austral\McpBundle\Tests\Fixtures;

use Psr\Clock\ClockInterface;

/**
 * Austral Frozen Clock of the tests.
 *
 * A clock that does not move by itself: the dates of the tests are known.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FrozenClock implements ClockInterface
{
  /**
   * @var \DateTimeImmutable
   */
  private \DateTimeImmutable $now;

  /**
   * FrozenClock constructor
   *
   * @param string $now
   */
  public function __construct(string $now)
  {
    $this->now = new \DateTimeImmutable($now);
  }

  /**
   * {@inheritDoc}
   */
  public function now(): \DateTimeImmutable
  {
    return $this->now;
  }

  /**
   * setNow
   * The clock moves only when the test says so.
   *
   * @param string $now
   *
   * @return void
   */
  public function setNow(string $now): void
  {
    $this->now = new \DateTimeImmutable($now);
  }
}
