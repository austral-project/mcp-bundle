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
 * Austral Path Configuration Test.
 *
 * The option "austral_mcp.path": /mcp by default, a safe path (it is used in the routes and in the patterns of the
 * firewalls), the parameter %austral_mcp.path% set before the other extensions are loaded (security.yaml), and a
 * path outside of the admin.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PathConfigurationTest extends TestCase
{
  public function testThePathIsMcpByDefault(): void
  {
    self::assertSame('/mcp', self::process([])['path']);
  }

  /**
   * validPaths
   *
   * @return iterable<string, array{string}>
   */
  public static function validPaths(): iterable
  {
    yield 'default' => ['/mcp'];
    yield 'two segments' => ['/ai/mcp'];
    yield 'underscore, dash and digits' => ['/Mcp_server-2'];
  }

  #[DataProvider('validPaths')]
  public function testAValidPathIsKept(string $path): void
  {
    self::assertSame($path, self::process(['path' => $path])['path']);
  }

  /**
   * invalidPaths
   *
   * @return iterable<string, array{mixed}>
   */
  public static function invalidPaths(): iterable
  {
    yield 'no leading slash' => ['mcp'];
    yield 'trailing slash' => ['/mcp/'];
    yield 'root' => ['/'];
    yield 'double slash' => ['//mcp'];
    yield 'empty segment' => ['/ai//mcp'];
    yield 'space' => ['/my mcp'];
    yield 'dot' => ['/mcp.json'];
    yield 'dot segment' => ['/ai/../mcp'];
    yield 'query' => ['/mcp?x=1'];
    yield 'regular expression' => ['/mcp$|/admin'];
    yield 'placeholder of a route' => ['/mcp/{id}'];
    yield 'percent' => ['/mcp%20'];
    yield 'not ascii' => ['/mcé'];
    yield 'line feed' => ["/mcp\n"];
    yield 'not a string' => [123];
  }

  #[DataProvider('invalidPaths')]
  public function testAnInvalidPathIsRefused(mixed $path): void
  {
    $this->expectException(InvalidConfigurationException::class);
    self::process(['path' => $path]);
  }

  public function testAnEmptyPathIsRefused(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('cannot contain an empty value');
    self::process(['path' => '']);
  }

  public function testTheMessageExplainsTheRule(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The path of the MCP server must start with "/", must not end with "/" and must contain only letters, digits, "/", "_" and "-"');
    self::process(['path' => '/mcp/']);
  }

  public function testTheParameterIsSetByThePrependAndByTheLoad(): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('app.mcp_path', '/ai/mcp');
    $extension = new AustralMcpExtension();
    $container->registerExtension($extension);
    $container->loadFromExtension('austral_mcp', ['path' => '%app.mcp_path%']);

    // Before the other extensions are loaded (the firewalls of security.yaml use it)
    $extension->prepend($container);
    self::assertSame('/ai/mcp', $container->getParameter('austral_mcp.path'));

    $loaded = new ContainerBuilder();
    $extension->load([['path' => '/ai/mcp']], $loaded);
    self::assertSame('/ai/mcp', $loaded->getParameter('austral_mcp.path'));
  }

  public function testTheDefaultParameter(): void
  {
    $container = new ContainerBuilder();
    $extension = new AustralMcpExtension();
    $container->registerExtension($extension);

    $extension->prepend($container);
    self::assertSame('/mcp', $container->getParameter('austral_mcp.path'));

    $loaded = new ContainerBuilder();
    $extension->load([], $loaded);
    self::assertSame('/mcp', $loaded->getParameter('austral_mcp.path'));
  }

  /**
   * overlappingPaths
   *
   * @return iterable<string, array{string, string}>
   */
  public static function overlappingPaths(): iterable
  {
    yield 'the path of the admin' => ['/austral-admin', '/austral-admin'];
    yield 'in the admin' => ['/austral-admin/mcp', '/austral-admin'];
    yield 'starts with the path of the admin' => ['/austral-admin-mcp', '/austral-admin'];
    yield 'parent of the admin' => ['/back', '/back/office'];
    yield 'admin at the root' => ['/mcp', '/'];
    yield 'admin with a trailing slash' => ['/admin/mcp', '/admin/'];
  }

  #[DataProvider('overlappingPaths')]
  public function testAPathOverlappingTheAdminIsRefused(string $path, string $adminPath): void
  {
    $container = new ContainerBuilder();
    $container->setParameter('austral_admin.path', $adminPath);

    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('must be outside of the path of the admin "austral_admin.path"');
    new AustralMcpExtension()->load([['path' => $path]], $container);
  }

  /**
   * separatePaths
   *
   * @return iterable<string, array{string, string|null}>
   */
  public static function separatePaths(): iterable
  {
    yield 'defaults' => ['/mcp', '/austral-admin'];
    yield 'admin starting with the name of the path' => ['/mcp', '/mcp-admin'];
    yield 'sibling segments' => ['/ai/mcp', '/ai-admin'];
    yield 'without admin-bundle' => ['/mcp', null];
  }

  #[DataProvider('separatePaths')]
  public function testAPathOutsideOfTheAdminIsAccepted(string $path, ?string $adminPath): void
  {
    $container = new ContainerBuilder();
    if (null !== $adminPath)
    {
      $container->setParameter('austral_admin.path', $adminPath);
    }

    new AustralMcpExtension()->load([['path' => $path]], $container);

    self::assertSame($path, $container->getParameter('austral_mcp.path'));
  }

  /**
   * process
   *
   * @param array<string, mixed> $config
   *
   * @return array{path: string}
   */
  private static function process(array $config): array
  {
    /** @var array{path: string} $processed */
    $processed = new Processor()->processConfiguration(new Configuration(), [$config]);

    return $processed;
  }
}
