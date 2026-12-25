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

namespace Austral\McpBundle\Listener;

use Austral\McpBundle\Repository\McpAccessTokenRepository;
use Austral\McpBundle\Repository\McpOAuthAuthorizationRepository;
use Austral\McpBundle\Repository\McpOAuthTokenRepository;
use Austral\SecurityBundle\Event\PasswordResetEvent;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Austral Password Reset Listener.
 *
 * A user who resets a forgotten password (SecurityEvents::PASSWORD_RESET, dispatched once the password is saved, in the
 * admin and in the application) loses every access of an AI to his account: his personal access tokens and his OAuth
 * authorizations, with their access tokens, their refresh tokens and their codes not used yet (a code is refused when its
 * authorization is revoked). All of them or none, in one transaction. A password changed in "my account" or by an
 * administrator revokes nothing.
 *
 * Also when OAuth is disabled: an authorization must not work again when it is enabled. An entity the application does
 * not have is left out.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PasswordResetListener
{
  /**
   * PasswordResetListener constructor
   *
   * @param EntityManagerInterface $doctrineEntityManager
   * @param string                 $accessTokenClass
   * @param string                 $authorizationClass
   * @param string                 $tokenClass
   * @param ClockInterface|null    $clock
   */
  public function __construct(
    private readonly EntityManagerInterface $doctrineEntityManager,
    private readonly string $accessTokenClass,
    private readonly string $authorizationClass,
    private readonly string $tokenClass,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * onPasswordReset
   *
   * @param PasswordResetEvent $event
   *
   * @return void
   */
  public function onPasswordReset(PasswordResetEvent $event): void
  {
    $user = $event->getUser();
    $now = $this->clock?->now() ?? new \DateTimeImmutable();
    $accessTokens = $this->repository($this->accessTokenClass);
    $authorizations = $this->repository($this->authorizationClass);
    $tokens = $this->repository($this->tokenClass);
    $this->doctrineEntityManager->getConnection()->transactional(static function () use ($user, $now, $accessTokens, $authorizations, $tokens): void {
      if ($accessTokens instanceof McpAccessTokenRepository)
      {
        $accessTokens->revokeByUser($user, $now);
      }
      if ($authorizations instanceof McpOAuthAuthorizationRepository)
      {
        $authorizations->revokeByUser($user, $now);
      }
      if ($tokens instanceof McpOAuthTokenRepository)
      {
        $tokens->revokeByUser($user, $now);
      }
    });
  }

  /**
   * repository
   *
   * @param string $class
   *
   * @return object|null Null when the application does not have the entity
   */
  private function repository(string $class): ?object
  {
    return class_exists($class) && !$this->doctrineEntityManager->getMetadataFactory()->isTransient($class) ? $this->doctrineEntityManager->getRepository($class) : null;
  }
}
