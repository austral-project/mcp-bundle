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

namespace Austral\McpBundle\Tests\OAuth;

use Austral\McpBundle\OAuth\OAuthEndpoints;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral OAuth Endpoints Test.
 *
 * OAuth is available when it is enabled, the request is secure or on a loopback host, and its host is trusted
 * (framework.trusted_hosts, or exactly localhost, 127.0.0.1 or ::1); without framework.trusted_hosts, a warning is
 * logged once, without the host of the request.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthEndpointsTest extends TestCase
{
  /**
   * Messages logged, by level.
   *
   * @var list<array{string, string}>
   */
  private array $logs = [];

  /**
   * Trusted hosts before the test.
   *
   * @var list<string>
   */
  private array $trustedHosts = [];

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->trustedHosts = array_values(array_map(static fn (string $pattern): string => substr($pattern, 1, -2), Request::getTrustedHosts()));
    Request::setTrustedHosts([]);
  }

  /**
   * tearDown
   *
   * @return void
   */
  protected function tearDown(): void
  {
    Request::setTrustedHosts($this->trustedHosts);
  }

  public function testWithoutTrustedHostsAPublicHostIsRefusedAndAWarningIsLoggedOnce(): void
  {
    $endpoints = $this->endpoints();

    self::assertFalse($endpoints->isAvailable(Request::create('https://www.example.com/mcp')));
    self::assertFalse($endpoints->isAvailable(Request::create('https://attacker.example/mcp')));

    self::assertCount(1, $this->logs);
    self::assertSame('warning', $this->logs[0][0]);
    self::assertStringContainsString('framework.trusted_hosts', $this->logs[0][1]);
    self::assertStringNotContainsString('example', $this->logs[0][1]);
  }

  public function testWithoutTrustedHostsTheLoopbackHostsAreAvailable(): void
  {
    $endpoints = $this->endpoints();

    self::assertTrue($endpoints->isAvailable(Request::create('http://localhost/mcp')));
    self::assertTrue($endpoints->isAvailable(Request::create('http://127.0.0.1:8000/mcp')));
    self::assertTrue($endpoints->isAvailable(Request::create('http://[::1]:8000/mcp')));
    self::assertSame([], $this->logs);
  }

  public function testWithTrustedHostsAPublicHostIsAvailable(): void
  {
    Request::setTrustedHosts(['^www\.example\.com$']);
    $endpoints = $this->endpoints();

    self::assertTrue($endpoints->isAvailable(Request::create('https://www.example.com/mcp')));
    // HTTPS is still required on a host that is not a loopback host
    self::assertFalse($endpoints->isAvailable(Request::create('http://www.example.com/mcp')));
    self::assertSame([], $this->logs);
  }

  public function testOAuthDisabledIsNeverAvailable(): void
  {
    $endpoints = new OAuthEndpoints($this->createStub(UrlGeneratorInterface::class), false, $this->logger());

    self::assertFalse($endpoints->isAvailable(Request::create('http://localhost/mcp')));
    self::assertFalse($endpoints->isAvailable(Request::create('https://www.example.com/mcp')));
    self::assertSame([], $this->logs);
  }

  /**
   * endpoints
   *
   * @return OAuthEndpoints OAuth enabled
   */
  private function endpoints(): OAuthEndpoints
  {
    return new OAuthEndpoints($this->createStub(UrlGeneratorInterface::class), true, $this->logger());
  }

  /**
   * logger
   *
   * @return AbstractLogger
   */
  private function logger(): AbstractLogger
  {
    $logs = &$this->logs;

    return new class($logs) extends AbstractLogger {
      /**
       * constructor
       *
       * @param list<array{string, string}> $logs
       */
      public function __construct(private array &$logs)
      {
      }

      /**
       * {@inheritDoc}
       *
       * @param string|\Stringable       $message
       * @param array<array-key, mixed> $context
       */
      public function log($level, $message, array $context = []): void
      {
        $this->logs[] = [(string) $level, (string) $message];
      }
    };
  }
}
