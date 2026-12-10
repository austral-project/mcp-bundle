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
 * Austral OAuth Configuration Test.
 *
 * The configuration "austral_mcp.oauth": disabled by default, the lifetimes of 1 hour, 30 days and 60 seconds,
 * bounded; the hosts of the redirect URIs of Claude, ChatGPT and the loopback interface by default, replaced by the
 * list of the application; the entities of OAuth.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthConfigurationTest extends TestCase
{
  public function testTheDefaults(): void
  {
    $config = self::process([]);

    self::assertSame([
      'enabled' => false,
      'access_token_lifetime' => 3600,
      'refresh_token_lifetime' => 2592000,
      'code_lifetime' => 60,
      'allowed_redirect_hosts' => ['claude.ai', 'chatgpt.com', 'localhost', '127.0.0.1'],
      'purge' => ['unused_client_days' => 30],
    ], $config['oauth']);
    self::assertSame([
      'access_token' => 'App\Entity\Austral\McpBundle\McpAccessToken',
      'oauth_client' => 'App\Entity\Austral\McpBundle\McpOAuthClient',
      'oauth_authorization' => 'App\Entity\Austral\McpBundle\McpOAuthAuthorization',
      'oauth_code' => 'App\Entity\Austral\McpBundle\McpOAuthCode',
      'oauth_token' => 'App\Entity\Austral\McpBundle\McpOAuthToken',
    ], $config['entities']);
  }

  public function testTheHostsOfTheApplicationReplaceTheDefaultOnes(): void
  {
    $config = self::process(['oauth' => ['enabled' => true, 'allowed_redirect_hosts' => ['claude.ai', 'chat.mistral.ai']]]);

    self::assertTrue($config['oauth']['enabled']);
    self::assertSame(['claude.ai', 'chat.mistral.ai'], $config['oauth']['allowed_redirect_hosts']);
  }

  /**
   * outOfBounds
   *
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function outOfBounds(): iterable
  {
    yield 'access token too short' => [['access_token_lifetime' => 299]];
    yield 'access token too long' => [['access_token_lifetime' => 86401]];
    yield 'refresh token too short' => [['refresh_token_lifetime' => 3599]];
    yield 'refresh token too long' => [['refresh_token_lifetime' => 7776001]];
    yield 'code too short' => [['code_lifetime' => 9]];
    yield 'code too long' => [['code_lifetime' => 601]];
    yield 'no day' => [['purge' => ['unused_client_days' => 0]]];
    yield 'more than a year' => [['purge' => ['unused_client_days' => 366]]];
    yield 'empty host' => [['allowed_redirect_hosts' => ['']]];
  }

  /**
   * @param array<string, mixed> $oauth
   */
  #[DataProvider('outOfBounds')]
  public function testTheValuesAreBounded(array $oauth): void
  {
    $this->expectException(InvalidConfigurationException::class);

    self::process(['oauth' => $oauth]);
  }

  /**
   * process
   *
   * @param array<string, mixed> $config
   *
   * @return array<string, mixed>
   */
  private static function process(array $config): array
  {
    return new Processor()->processConfiguration(new Configuration(), [$config]);
  }
}
