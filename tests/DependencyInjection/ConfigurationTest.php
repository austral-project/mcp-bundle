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

use Austral\McpBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * Austral Configuration Test.
 *
 * The configuration "austral_mcp": no module by default (opt-in), the generic actions enabled by default, the names
 * of the modules usable in the names of the tools.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ConfigurationTest extends TestCase
{
  public function testNoModuleIsExposedByDefault(): void
  {
    $config = self::process([]);

    self::assertSame([], $config['modules']);
    self::assertSame('App\Entity\Austral\McpBundle\McpAccessToken', $config['entities']['access_token']);
  }

  public function testAModuleIsNormalized(): void
  {
    $config = self::process([
      'modules' => [
        'news' => [
          'admin_module' => 'news',
          'description' => 'News of the site',
          'actions' => ['update' => false],
          'fields' => ['exclude' => ['publishedAt'], 'descriptions' => ['metaTitle' => 'SEO title, 60 characters max']],
          'extra_actions' => ['publish' => 'App\Mcp\News\PublishAction'],
        ],
      ],
    ]);

    self::assertSame([
      'admin_module' => 'news',
      'description' => 'News of the site',
      'actions' => ['update' => false, 'list' => true, 'get' => true],
      'fields' => ['exclude' => ['publishedAt'], 'descriptions' => ['metaTitle' => 'SEO title, 60 characters max']],
      'extra_actions' => ['publish' => 'App\Mcp\News\PublishAction'],
    ], $config['modules']['news']);
  }

  public function testTheDefaultsOfAModule(): void
  {
    $config = self::process(['modules' => ['news-reader' => ['admin_module' => 'news']]]);

    self::assertSame([
      'admin_module' => 'news',
      'description' => null,
      'actions' => ['list' => true, 'get' => true, 'update' => true],
      'fields' => ['exclude' => [], 'descriptions' => []],
      'extra_actions' => [],
    ], $config['modules']['news-reader']);
  }

  public function testSeveralModulesCanUseTheSameModuleOfTheAdmin(): void
  {
    $config = self::process(['modules' => ['news' => ['admin_module' => 'news'], 'news_reader' => ['admin_module' => 'news']]]);

    self::assertSame(['news', 'news_reader'], array_keys($config['modules']));
  }

  public function testTheEntityOfTheTokensCanBeChanged(): void
  {
    self::assertSame('App\Entity\Token', self::process(['entities' => ['access_token' => 'App\Entity\Token']])['entities']['access_token']);
  }

  public function testTheAdminModuleIsRequired(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('admin_module');
    self::process(['modules' => ['news' => ['description' => 'News']]]);
  }

  public function testTheAdminModuleCannotBeEmpty(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    self::process(['modules' => ['news' => ['admin_module' => '']]]);
  }

  /**
   * invalidNames
   *
   * @return iterable<string, array{string}>
   */
  public static function invalidNames(): iterable
  {
    yield 'space' => ['my news'];
    yield 'dot' => ['news.reader'];
    yield 'slash' => ['security/users'];
    yield 'leading underscore' => ['_news'];
  }

  #[DataProvider('invalidNames')]
  public function testTheNameOfAModuleIsANameOfTool(string $name): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The names of the MCP modules must contain only letters, digits, "_" and "-"');
    self::process(['modules' => [$name => ['admin_module' => 'news']]]);
  }

  /**
   * process
   *
   * @param array<string, mixed> $config
   *
   * @return array{modules: array<string, array<string, mixed>>, entities: array{access_token: string}}
   */
  private static function process(array $config): array
  {
    /** @var array{modules: array<string, array<string, mixed>>, entities: array{access_token: string}} $processed */
    $processed = new Processor()->processConfiguration(new Configuration(), [$config]);

    return $processed;
  }
}
