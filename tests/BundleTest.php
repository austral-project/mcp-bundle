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

namespace Austral\McpBundle\Tests;

use Austral\McpBundle\AustralMcpBundle;
use Austral\McpBundle\DependencyInjection\AustralMcpExtension;
use Austral\McpBundle\DependencyInjection\Compiler\McpModulePass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Yaml\Yaml;

/**
 * Austral Mcp Bundle Test.
 *
 * The bundle adds its extension and the pass of the MCP modules (after the pass of the modules of the admin), and
 * its path is the root of the package (modern structure): Symfony looks there for config/ and translations/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class BundleTest extends TestCase
{
  public function testTheBundleAddsItsExtensionAndItsPass(): void
  {
    $bundle = new AustralMcpBundle();
    $container = new ContainerBuilder();
    $bundle->build($container);

    self::assertInstanceOf(AustralMcpExtension::class, $bundle->getContainerExtension());
    self::assertSame('austral_mcp', $bundle->getContainerExtension()->getAlias());
    self::assertSame('https://austral.dev/schema/dic/austral_mcp', $bundle->getContainerExtension()->getNamespace());
    $passes = array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => $pass instanceof McpModulePass);
    self::assertCount(1, $passes);
  }

  public function testThePassRunsAfterTheModulesOfTheAdmin(): void
  {
    // ModuleRegistryPass of admin-bundle has the priority 0
    self::assertLessThan(0, McpModulePass::PRIORITY);
  }

  public function testThePathIsTheRootOfThePackage(): void
  {
    self::assertSame(\dirname(__DIR__), new AustralMcpBundle()->getPath());
  }

  /**
   * resourceFiles
   *
   * @return iterable<string, array{string}>
   */
  public static function resourceFiles(): iterable
  {
    foreach (['config/services.yaml', 'config/routes.yaml', 'translations/austral.en.yaml', 'translations/austral.fr.yaml'] as $file)
    {
      yield $file => [$file];
    }
  }

  #[DataProvider('resourceFiles')]
  public function testTheResourcesAreAtTheRootOfThePackage(string $file): void
  {
    self::assertFileExists(new AustralMcpBundle()->getPath().'/'.$file);
  }

  public function testNoResourceIsLeftInTheOldStructure(): void
  {
    self::assertDirectoryDoesNotExist(\dirname(__DIR__).'/src/Resources');
  }

  public function testTheTranslationsHaveTheSameKeys(): void
  {
    $path = new AustralMcpBundle()->getPath().'/translations';
    $en = Yaml::parseFile("{$path}/austral.en.yaml");
    $fr = Yaml::parseFile("{$path}/austral.fr.yaml");
    self::assertIsArray($en);
    self::assertIsArray($fr);
    self::assertSame(self::keys($en), self::keys($fr));
  }

  /**
   * errorsOfTheServer
   * Errors of the cleaning of the HTML and of the list of the tools, by locale.
   *
   * @return iterable<string, array{string, string, string}>
   */
  public static function errorsOfTheServer(): iterable
  {
    yield 'en, too long' => ['en', 'html_too_long', 'An HTML value is longer than %max% bytes: send a shorter text.'];
    yield 'fr, too long' => ['fr', 'html_too_long', 'Une valeur HTML dépasse %max% octets : envoyez un texte plus court.'];
    yield 'en, invalid' => ['en', 'html_invalid', 'An HTML value could not be cleaned (malformed or nested tags): send a simpler HTML.'];
    yield 'fr, invalid' => ['fr', 'html_invalid', 'Une valeur HTML n\'a pas pu être nettoyée (balises mal formées ou imbriquées) : envoyez un HTML plus simple.'];
    yield 'en, list failed' => ['en', 'list_failed', 'The list of the tools could not be built because of an error of the server. Try again later.'];
    yield 'fr, list failed' => ['fr', 'list_failed', 'La liste des outils n\'a pas pu être construite à cause d\'une erreur du serveur. Réessayez plus tard.'];
  }

  #[DataProvider('errorsOfTheServer')]
  public function testTheErrorsOfTheHtmlAndOfTheListAreTranslated(string $locale, string $key, string $expected): void
  {
    $translations = Yaml::parseFile(new AustralMcpBundle()->getPath()."/translations/austral.{$locale}.yaml");

    self::assertIsArray($translations);
    self::assertSame($expected, $translations['mcp']['errors'][$key] ?? null);
  }

  /**
   * keys
   * Keys of a tree of translations, flattened and sorted.
   *
   * @param array<array-key, mixed> $tree
   * @param string                  $prefix
   *
   * @return list<string>
   */
  private static function keys(array $tree, string $prefix = ''): array
  {
    $keys = [];
    foreach ($tree as $key => $value)
    {
      $keys = [...$keys, ...(\is_array($value) ? self::keys($value, "{$prefix}{$key}.") : ["{$prefix}{$key}"])];
    }
    sort($keys);

    return $keys;
  }
}
