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

namespace Austral\McpBundle\Security;

use Austral\McpBundle\EntityManager\McpAccessTokenEntityManager;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Austral Access Token Handler.
 *
 * The user of a personal access token, for the authenticator "access_token" of the firewall of the MCP server
 * (security.yaml of the application, see the recipe). A token that is unknown, revoked or expired is refused with
 * the same error. The user is the user of the token itself, never loaded again by its identifier (his id,
 * User::getUserIdentifier() of the security-bundle: the user provider also looks for it by username or email, and a
 * login saved before UniqueLogin may be the one of another account). It is then checked by the user checker of the
 * firewall (an inactive user is refused). The date of the last use is saved at most once a minute.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccessTokenHandler implements AccessTokenHandlerInterface
{
  /**
   * Seconds between two saves of the date of the last use.
   */
  public const int LAST_USE_DELAY = 60;

  /**
   * AccessTokenHandler constructor
   *
   * @param McpAccessTokenEntityManager $tokens
   * @param AccessTokenGenerator        $generator
   * @param ClockInterface|null         $clock
   */
  public function __construct(
    private readonly McpAccessTokenEntityManager $tokens,
    private readonly AccessTokenGenerator $generator,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @throws BadCredentialsException when the token is unknown, revoked or expired
   */
  public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
  {
    $now = $this->clock?->now() ?? new \DateTimeImmutable();
    $token = $this->generator->isWellFormed($accessToken) ? $this->tokens->getRepository()?->retrieveByHash($this->generator->hash($accessToken)) : null;
    if (null === $token || !$token->isValid($now))
    {
      throw new BadCredentialsException('Invalid access token.');
    }
    if (null === $token->getLastUsedAt() || $token->getLastUsedAt()->getTimestamp() + self::LAST_USE_DELAY <= $now->getTimestamp())
    {
      $token->setLastUsedAt($now);
      $this->tokens->update($token);
    }

    $user = $token->getUser();

    return new UserBadge($user->getUserIdentifier(), static fn (): UserInterface => $user);
  }
}
