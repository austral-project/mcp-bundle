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

use Austral\McpBundle\EntityManager\McpAccessTokenEntityManager;
use Austral\McpBundle\Security\AccessTokenGenerator;
use Austral\McpBundle\Security\AccessTokenIssuer;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\FrozenClock;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Austral Access Token Issuer Test.
 *
 * The tokens of the command and of "my account": the token is given once, only its hash and its prefix are saved,
 * with the dates of the clock; the name and the number of days are checked (MAX_DAYS at most); a revocation is
 * saved once.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccessTokenIssuerTest extends McpTestCase
{
  public function testATokenIsIssued(): void
  {
    $issued = $this->issuer()->issue($this->findUser('editor'), '  Claude  ', 30);

    $generator = new AccessTokenGenerator();
    self::assertTrue($generator->isWellFormed($issued->token));
    $this->doctrine()->clear();
    $tokens = $this->doctrine()->getRepository(McpAccessToken::class)->findAll();
    self::assertCount(1, $tokens);
    $token = $tokens[0];
    self::assertSame($issued->entity->getId(), $token->getId());
    self::assertSame('Claude', $token->getName());
    self::assertSame('editor', $token->getUser()->getUserIdentifier());
    self::assertSame($generator->hash($issued->token), $token->getTokenHash());
    self::assertSame($generator->displayPrefix($issued->token), $token->getTokenPrefix());
    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:00:00'), $token->getCreatedAt());
    self::assertEquals(new \DateTimeImmutable('2027-01-08 10:00:00'), $token->getExpiresAt());
    // The token is not dumped
    self::assertSame('*****', $issued->__debugInfo()['token']);
  }

  /**
   * invalidValues
   *
   * @return iterable<string, array{string, int}>
   */
  public static function invalidValues(): iterable
  {
    yield 'empty name' => ['  ', 30];
    yield 'name too long' => [str_repeat('é', AccessTokenIssuer::NAME_MAX_LENGTH + 1), 30];
    yield 'no day' => ['Claude', 0];
    yield 'negative' => ['Claude', -1];
    yield 'more than the maximum' => ['Claude', AccessTokenIssuer::MAX_DAYS + 1];
  }

  #[DataProvider('invalidValues')]
  public function testTheValuesAreChecked(string $name, int $days): void
  {
    try
    {
      $this->issuer()->issue($this->findUser('editor'), $name, $days);
      self::fail('A token is issued with invalid values.');
    }
    catch (\InvalidArgumentException)
    {
    }
    self::assertSame([], $this->doctrine()->getRepository(McpAccessToken::class)->findAll());
  }

  public function testTheLimits(): void
  {
    self::assertTrue(AccessTokenIssuer::isValidDays(1));
    self::assertTrue(AccessTokenIssuer::isValidDays(AccessTokenIssuer::MAX_DAYS));
    self::assertTrue(AccessTokenIssuer::isValidName(str_repeat('é', AccessTokenIssuer::NAME_MAX_LENGTH)));
  }

  public function testATokenIsRevokedOnce(): void
  {
    [, $token] = $this->accessToken('editor');
    $issuer = $this->issuer();

    self::assertTrue($issuer->revoke($token));
    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:00:00'), $token->getRevokedAt());
    self::assertFalse($issuer->revoke($token));
    $this->doctrine()->clear();
    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:00:00'), $this->doctrine()->find(McpAccessToken::class, $token->getId())?->getRevokedAt());
  }

  /**
   * issuer
   *
   * @return AccessTokenIssuer
   */
  private function issuer(): AccessTokenIssuer
  {
    return new AccessTokenIssuer($this->service(McpAccessTokenEntityManager::class), new AccessTokenGenerator(), new FrozenClock('2026-12-09 10:00:00'));
  }
}
