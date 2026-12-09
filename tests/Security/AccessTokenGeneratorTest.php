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

namespace Austral\McpBundle\Tests\Security;

use Austral\McpBundle\Security\AccessTokenGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Austral Access Token Generator Test.
 *
 * A token is a recognizable prefix and 32 random bytes; only its SHA-256 is stored, with its first characters.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccessTokenGeneratorTest extends TestCase
{
  public function testATokenHasThePrefixAndRandomBytes(): void
  {
    $token = new AccessTokenGenerator()->generate();

    self::assertMatchesRegularExpression('/^austral_mcp_[0-9a-f]{64}$/D', $token);
  }

  public function testTheTokensAreDifferent(): void
  {
    $generator = new AccessTokenGenerator();
    $tokens = [];
    for ($i = 0; $i < 20; ++$i)
    {
      $tokens[] = $generator->generate();
    }

    self::assertCount(20, array_unique($tokens));
  }

  public function testTheHashIsTheSha256OfTheToken(): void
  {
    $generator = new AccessTokenGenerator();
    $token = $generator->generate();

    self::assertSame(hash('sha256', $token), $generator->hash($token));
    self::assertStringNotContainsString(substr($token, \strlen(AccessTokenGenerator::PREFIX)), $generator->hash($token));
  }

  public function testTheDisplayPrefix(): void
  {
    $generator = new AccessTokenGenerator();
    $token = $generator->generate();

    self::assertSame(substr($token, 0, 16), $generator->displayPrefix($token));
    self::assertStringStartsWith(AccessTokenGenerator::PREFIX, $generator->displayPrefix($token));
  }

  public function testAGeneratedTokenIsWellFormed(): void
  {
    $generator = new AccessTokenGenerator();

    self::assertTrue($generator->isWellFormed($generator->generate()));
  }

  /**
   * malformedTokens
   *
   * @return iterable<string, array{string}>
   */
  public static function malformedTokens(): iterable
  {
    yield 'empty' => [''];
    yield 'without prefix' => [str_repeat('a', 64)];
    yield 'other prefix' => ['github_pat_'.str_repeat('a', 64)];
    yield 'too short' => ['austral_mcp_'.str_repeat('a', 63)];
    yield 'too long' => ['austral_mcp_'.str_repeat('a', 65)];
    yield 'uppercase' => ['austral_mcp_'.str_repeat('A', 64)];
    yield 'new line' => ['austral_mcp_'.str_repeat('a', 64)."\n"];
  }

  #[DataProvider('malformedTokens')]
  public function testAMalformedTokenIsRefused(string $token): void
  {
    self::assertFalse(new AccessTokenGenerator()->isWellFormed($token));
  }
}
