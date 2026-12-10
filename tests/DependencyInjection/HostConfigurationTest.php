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

namespace Austral\McpBundle\Tests\DependencyInjection;

use Austral\McpBundle\DependencyInjection\AustralMcpExtension;
use Austral\McpBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Austral Host Configuration Test.
 *
 * The option "austral_mcp.host": none by default (every host), a host name as the host of the admin
 * (austral_admin.host, same rule), the parameter %austral_mcp.host% ("" without host) set before the other
 * extensions are loaded (security.yaml), the path of the MCP server outside of the admin when both can answer on
 * the same host, and a host of the MCP server required with OAuth when the admin has its own host.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class HostConfigurationTest extends TestCase
{
  public function testNoHostByDefault(): void
  {
    self::assertNull(self::process([])['host']);
  }

  /**
   * validHosts
   *
   * @return iterable<string, array{string, string}>
   */
  public static function validHosts(): iterable
  {
    yield 'subdomain' => ['mcp.example.com', 'mcp.example.com'];
    yield 'domain' => ['example.com', 'example.com'];
    yield 'one label' => ['localhost', 'localhost'];
    yield 'dash and digits' => ['mcp-2.example.com', 'mcp-2.example.com'];
    yield 'upper case and spaces' => [' MCP.Example.com ', 'mcp.example.com'];
  }

  #[DataProvider('validHosts')]
  public function testAValidHostIsKept(string $host, string $expected): void
  {
    self::assertSame($expected, self::process(['host' => $host])['host']);
  }

  /**
   * invalidHosts
   *
   * @return iterable<string, array{mixed}>
   */
  public static function invalidHosts(): iterable
  {
    yield 'empty' => [''];
    yield 'scheme' => ['https://mcp.example.com'];
    yield 'port' => ['mcp.example.com:8443'];
    yield 'path' => ['mcp.example.com/mcp'];
    yield 'placeholder of a route' => ['{subdomain}.example.com'];
    yield 'trailing dot' => ['mcp.example.com.'];
    yield 'empty label' => ['mcp..example.com'];
    yield 'leading dash' => ['-mcp.example.com'];
    yield 'underscore' => ['mcp_server.example.com'];
    yield 'regular expression' => ['mcp\.example\.com'];
    yield 'wildcard' => ['*.example.com'];
    yield 'not ascii' => ['mcé.example.com'];
    yield 'not a string' => [123];
  }

  #[DataProvider('invalidHosts')]
  public function testAnInvalidHostIsRefused(mixed $host): void
  {
    $this->expectException(InvalidConfigurationException::class);
    self::process(['host' => $host]);
  }

  public function testTheMessageExplainsTheRule(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The host of the MCP server must be a host name without scheme, port, path or placeholder (mcp.example.com), or null');
    self::process(['host' => 'https://mcp.example.com']);
  }

  public function testTheParameterIsSetByThePrependAndByTheLoad(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('app.mcp_host', 'mcp.example.com');
    $extension = new AustralMcpExtension();
    $container->registerExtension($extension);
    $container->loadFromExtension('austral_mcp', ['host' => '%app.mcp_host%']);

    // Before the other extensions are loaded (the firewalls of security.yaml use it)
    $extension->prepend($container);
    self::assertSame('mcp.example.com', $container->getParameter('austral_mcp.host'));

    $loaded = new ContainerBuilder();
    $extension->load([['host' => 'mcp.example.com']], $loaded);
    self::assertSame('mcp.example.com', $loaded->getParameter('austral_mcp.host'));
  }

  public function testTheParameterIsEmptyWithoutHost(): void
  {
    $container = new ContainerBuilder();
    $extension = new AustralMcpExtension();
    $container->registerExtension($extension);

    $extension->prepend($container);
    self::assertSame('', $container->getParameter('austral_mcp.host'));

    $loaded = new ContainerBuilder();
    $extension->load([], $loaded);
    self::assertSame('', $loaded->getParameter('austral_mcp.host'));
  }

  /**
   * overlappingPaths
   *
   * @return iterable<string, array{string, string|null, string, string}>
   */
  public static function overlappingPaths(): iterable
  {
    yield 'same host' => ['/austral-admin/mcp', 'www.example.com', '/austral-admin', 'www.example.com'];
    yield 'MCP server on every host' => ['/austral-admin', null, '/austral-admin', 'admin.example.com'];
    yield 'admin on every host' => ['/austral-admin/mcp', 'mcp.example.com', '/austral-admin', ''];
    yield 'admin at the root of its host, MCP server on every host' => ['/mcp', null, '', 'admin.example.com'];
    yield 'admin at the root of the host of the MCP server' => ['/mcp', 'admin.example.com', '', 'admin.example.com'];
    yield 'host of the admin in another case' => ['/austral-admin', 'admin.example.com', '/austral-admin', 'Admin.Example.com'];
  }

  #[DataProvider('overlappingPaths')]
  public function testAPathOverlappingTheAdminOnTheSameHostIsRefused(string $path, ?string $host, string $adminPath, string $adminHost): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('austral_admin.path', $adminPath);
    $container->setParameter('austral_admin.host', $adminHost);

    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('or the MCP server must have another host than the admin ("austral_mcp.host")');
    new AustralMcpExtension()->load([['path' => $path] + (null !== $host ? ['host' => $host] : [])], $container);
  }

  /**
   * separatePaths
   *
   * @return iterable<string, array{string, string|null, string|null, string|null}>
   */
  public static function separatePaths(): iterable
  {
    yield 'admin at the root of its host' => ['/mcp', 'mcp.example.com', '', 'admin.example.com'];
    yield 'same path on two hosts' => ['/austral-admin', 'mcp.example.com', '/austral-admin', 'admin.example.com'];
    yield 'MCP server in the path of the admin, on another host' => ['/austral-admin/mcp', 'mcp.example.com', '/austral-admin', 'admin.example.com'];
    yield 'no host, separate paths' => ['/mcp', null, '/austral-admin', ''];
    yield 'without the parameter of the host of the admin' => ['/mcp', 'mcp.example.com', '/austral-admin', null];
  }

  #[DataProvider('separatePaths')]
  public function testAPathOnAnotherHostOrOutsideOfTheAdminIsAccepted(string $path, ?string $host, ?string $adminPath, ?string $adminHost): void
  {
    $container = new ContainerBuilder();
    if (null !== $adminPath)
    {
      $container->setParameter('austral_admin.path', $adminPath);
    }
    if (null !== $adminHost)
    {
      $container->setParameter('austral_admin.host', $adminHost);
    }

    new AustralMcpExtension()->load([['path' => $path] + (null !== $host ? ['host' => $host] : [])], $container);

    self::assertSame($path, $container->getParameter('austral_mcp.path'));
    self::assertSame($host ?? '', $container->getParameter('austral_mcp.host'));
  }

  public function testOAuthNeedsTheHostOfTheMcpServerWhenTheAdminHasAHost(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('austral_admin.path', '/austral-admin');
    $container->setParameter('austral_admin.host', 'admin.example.com');

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('The admin has its own host "austral_admin.host" (admin.example.com) and OAuth is enabled ("austral_mcp.oauth.enabled"): define the host of the MCP server "austral_mcp.host"');
    new AustralMcpExtension()->load([['oauth' => ['enabled' => true]]], $container);
  }

  /**
   * hostsWithOAuth
   *
   * @return iterable<string, array{string|null, string, bool}>
   */
  public static function hostsWithOAuth(): iterable
  {
    yield 'admin with a host, OAuth disabled' => [null, 'admin.example.com', false];
    yield 'admin with a host, MCP server with a host, OAuth enabled' => ['mcp.example.com', 'admin.example.com', true];
    yield 'no host, OAuth enabled' => [null, '', true];
    yield 'MCP server with a host, admin without, OAuth enabled' => ['mcp.example.com', '', true];
  }

  #[DataProvider('hostsWithOAuth')]
  public function testTheHostsAreAcceptedWithOrWithoutOAuth(?string $host, string $adminHost, bool $oauth): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('austral_admin.path', '/austral-admin');
    $container->setParameter('austral_admin.host', $adminHost);

    new AustralMcpExtension()->load([['oauth' => ['enabled' => $oauth]] + (null !== $host ? ['host' => $host] : [])], $container);

    self::assertSame($host ?? '', $container->getParameter('austral_mcp.host'));
    self::assertSame($oauth, $container->getParameter('austral_mcp.oauth.enabled'));
  }

  /**
   * process
   *
   * @param array<string, mixed> $config
   *
   * @return array{host: string|null}
   */
  private static function process(array $config): array
  {
    /** @var array{host: string|null} $processed */
    $processed = new Processor()->processConfiguration(new Configuration(), [$config]);

    return $processed;
  }
}
