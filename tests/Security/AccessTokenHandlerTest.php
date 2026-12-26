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
use Austral\McpBundle\Security\AccessTokenHandler;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\FrozenClock;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tests\Fixtures\Security\User;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

/**
 * Austral Access Token Handler Test.
 *
 * A valid token gives its user to the firewall and saves the date of its use; a token that is unknown, malformed,
 * expired or revoked is refused with the same error.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccessTokenHandlerTest extends McpTestCase
{
  /**
   * @var FrozenClock
   */
  private FrozenClock $clock;

  public function testAValidTokenGivesItsUser(): void
  {
    [$token] = $this->accessToken('editor', '2027-01-01 00:00:00');

    // The identifier of the badge is the id of the user (User::getUserIdentifier() of the security-bundle)
    self::assertSame($this->findUser('editor')->getId(), $this->handler()->getUserBadgeFrom($token)->getUserIdentifier());
  }

  public function testTheUserOfTheBadgeIsTheUserOfTheToken(): void
  {
    [$token, $entity] = $this->accessToken('editor', '2027-01-01 00:00:00');
    $badge = $this->handler()->getUserBadgeFrom($token);

    // The user is not loaded again by the user provider of the firewall
    self::assertNotNull($badge->getUserLoader());
    self::assertSame($entity->getUser(), $badge->getUser());
  }

  public function testTheUserIsNotFoundAgainByItsIdentifier(): void
  {
    $impostor = $this->user('impostor', UserInterface::USER_TYPE_ADMIN);
    $this->doctrine()->flush();
    $id = $impostor->getId();
    [$token] = $this->accessToken('impostor', '2027-01-01 00:00:00');
    // A login saved before UniqueLogin: the username of "impostor" is the email of "editor", a user provider that
    // finds a user by username or email could give "editor" (written in SQL, the security-bundle refuses it now)
    $this->doctrine()->getConnection()->executeStatement('UPDATE austral_security_user SET username = ? WHERE id = ?', ['editor@austral.dev', $id]);
    $this->doctrine()->clear();
    $badge = $this->handler()->getUserBadgeFrom($token);

    $user = $badge->getUser();
    self::assertSame($id, $badge->getUserIdentifier());
    self::assertInstanceOf(User::class, $user);
    self::assertSame($id, $user->getId());
    self::assertSame('editor@austral.dev', $user->getUsername());
    self::assertNotSame($this->findUser('editor')->getId(), $user->getId());
  }

  public function testTheLastUseIsSaved(): void
  {
    [$token, $entity] = $this->accessToken('editor', '2027-01-01 00:00:00');
    $this->handler()->getUserBadgeFrom($token);

    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:00:00'), $this->reloadToken($entity)->getLastUsedAt());
  }

  public function testTheLastUseIsSavedAtMostOnceAMinute(): void
  {
    [$token, $entity] = $this->accessToken('editor', '2027-01-01 00:00:00');
    $handler = $this->handler();
    $handler->getUserBadgeFrom($token);

    $this->clock->setNow('2026-12-09 10:00:59');
    $handler->getUserBadgeFrom($token);
    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:00:00'), $this->reloadToken($entity)->getLastUsedAt());

    $this->clock->setNow('2026-12-09 10:01:00');
    $handler->getUserBadgeFrom($token);
    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:01:00'), $this->reloadToken($entity)->getLastUsedAt());
  }

  public function testAnUnknownTokenIsRefused(): void
  {
    $this->accessToken('editor', '2027-01-01 00:00:00');

    $this->expectException(BadCredentialsException::class);
    $this->expectExceptionMessage('Invalid access token.');
    $this->handler()->getUserBadgeFrom(new AccessTokenGenerator()->generate());
  }

  /**
   * malformedTokens
   *
   * @return iterable<string, array{string}>
   */
  public static function malformedTokens(): iterable
  {
    yield 'empty' => [''];
    yield 'other prefix' => ['ghp_'.str_repeat('a', 64)];
    yield 'too short' => ['austral_mcp_abc'];
  }

  #[DataProvider('malformedTokens')]
  public function testAMalformedTokenIsRefused(string $token): void
  {
    $this->expectException(BadCredentialsException::class);
    $this->handler()->getUserBadgeFrom($token);
  }

  public function testTheHashOfATokenIsNotAToken(): void
  {
    [, $entity] = $this->accessToken('editor', '2027-01-01 00:00:00');

    $this->expectException(BadCredentialsException::class);
    $this->handler()->getUserBadgeFrom($entity->getTokenHash());
  }

  public function testAnExpiredTokenIsRefused(): void
  {
    [$token, $entity] = $this->accessToken('editor', '2026-12-09 09:59:59');

    try
    {
      $this->handler()->getUserBadgeFrom($token);
      self::fail('An expired token was accepted.');
    }
    catch (BadCredentialsException $exception)
    {
      self::assertSame('Invalid access token.', $exception->getMessage());
    }
    self::assertNull($this->reloadToken($entity)->getLastUsedAt());
  }

  public function testATokenExpiresAtItsDate(): void
  {
    [$token] = $this->accessToken('editor', '2026-12-09 10:00:00');

    $this->expectException(BadCredentialsException::class);
    $this->handler()->getUserBadgeFrom($token);
  }

  public function testARevokedTokenIsRefused(): void
  {
    [$token] = $this->accessToken('editor', '2027-01-01 00:00:00', '2026-12-08 00:00:00');

    $this->expectException(BadCredentialsException::class);
    $this->expectExceptionMessage('Invalid access token.');
    $this->handler()->getUserBadgeFrom($token);
  }

  /**
   * handler
   * The handler of the bundle, with a clock frozen on 2026-12-09 10:00:00.
   *
   * @return AccessTokenHandler
   */
  private function handler(): AccessTokenHandler
  {
    $this->clock = new FrozenClock('2026-12-09 10:00:00');

    return new AccessTokenHandler($this->service(McpAccessTokenEntityManager::class), new AccessTokenGenerator(), $this->clock);
  }

  /**
   * reloadToken
   *
   * @param McpAccessToken $token
   *
   * @return McpAccessToken
   */
  private function reloadToken(McpAccessToken $token): McpAccessToken
  {
    $id = $token->getId();
    $this->doctrine()->clear();
    $fresh = $this->doctrine()->find(McpAccessToken::class, $id);
    self::assertInstanceOf(McpAccessToken::class, $fresh);

    return $fresh;
  }
}
