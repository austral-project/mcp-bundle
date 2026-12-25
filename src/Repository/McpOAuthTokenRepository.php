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

namespace Austral\McpBundle\Repository;

use Austral\EntityBundle\Repository\EntityRepository;
use Austral\McpBundle\Entity\Interfaces\McpOAuthAuthorizationInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthTokenInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;

/**
 * Austral Mcp OAuth Token Repository.
 *
 * @extends EntityRepository<McpOAuthTokenInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class McpOAuthTokenRepository extends EntityRepository
{
  /**
   * retrieveByHash
   *
   * @param string $hash SHA-256 of the token
   * @param string $type McpOAuthTokenInterface::TYPE_ACCESS or TYPE_REFRESH
   *
   * @return McpOAuthTokenInterface|null With its authorization, its client and its user
   */
  public function retrieveByHash(string $hash, string $type): ?McpOAuthTokenInterface
  {
    $token = $this->createQueryBuilder('root')
      ->addSelect('authorization', 'client', 'user')
      ->innerJoin('root.authorization', 'authorization')
      ->innerJoin('authorization.client', 'client')
      ->innerJoin('authorization.user', 'user')
      ->where('root.tokenHash = :hash')
      ->andWhere('root.type = :type')
      ->setParameter('hash', $hash)
      ->setParameter('type', $type)
      ->getQuery()
      ->getOneOrNullResult();

    return $token instanceof McpOAuthTokenInterface ? $token : null;
  }

  /**
   * revokeByAuthorization
   * Revokes every token of an authorization not revoked yet.
   *
   * @param McpOAuthAuthorizationInterface $authorization
   * @param \DateTimeImmutable             $now
   *
   * @return int Number of tokens revoked
   */
  public function revokeByAuthorization(McpOAuthAuthorizationInterface $authorization, \DateTimeImmutable $now): int
  {
    $revoked = $this->getEntityManager()
      ->createQuery(\sprintf('UPDATE %s token SET token.revokedAt = :now WHERE token.authorization = :authorization AND token.revokedAt IS NULL', $this->getEntityName()))
      ->setParameter('now', $now)
      ->setParameter('authorization', $authorization->getId())
      ->execute();

    return \is_int($revoked) ? $revoked : 0;
  }

  /**
   * markUsed
   * Marks the refresh token used, if no other request did it before (a single UPDATE: two requests at the same time
   * cannot both use it).
   *
   * @param McpOAuthTokenInterface $token
   * @param \DateTimeImmutable     $now
   *
   * @return bool False when it was already used
   */
  public function markUsed(McpOAuthTokenInterface $token, \DateTimeImmutable $now): bool
  {
    $updated = $this->getEntityManager()
      ->createQuery(\sprintf('UPDATE %s token SET token.usedAt = :now WHERE token.id = :id AND token.usedAt IS NULL', $this->getEntityName()))
      ->setParameter('now', $now)
      ->setParameter('id', $token->getId())
      ->execute();
    if (1 !== $updated)
    {
      return false;
    }
    $token->setUsedAt($now);

    return true;
  }

  /**
   * deletePurgeable
   * Deletes the tokens expired (a rotated refresh token is kept until then: a second use revokes its
   * authorization) and the tokens of the authorizations revoked.
   *
   * @param \DateTimeImmutable $now
   *
   * @return int Number of tokens deleted
   */
  public function deletePurgeable(\DateTimeImmutable $now): int
  {
    $deleted = $this->getEntityManager()
      ->createQuery(\sprintf(
        'DELETE FROM %s token WHERE token.expiresAt < :now OR IDENTITY(token.authorization) IN (SELECT authorization.id FROM %s authorization WHERE authorization.revokedAt IS NOT NULL)',
        $this->getEntityName(),
        McpOAuthAuthorizationInterface::class,
      ))
      ->setParameter('now', $now)
      ->execute();

    return \is_int($deleted) ? $deleted : 0;
  }

  /**
   * revokeByUser
   * Revokes every token of the authorizations of a user, not revoked yet.
   *
   * @param UserInterface      $user
   * @param \DateTimeImmutable $now
   *
   * @return int Number of tokens revoked
   */
  public function revokeByUser(UserInterface $user, \DateTimeImmutable $now): int
  {
    $revoked = $this->getEntityManager()
      ->createQuery(\sprintf(
        'UPDATE %s token SET token.revokedAt = :now WHERE token.revokedAt IS NULL AND IDENTITY(token.authorization) IN (SELECT authorization.id FROM %s authorization WHERE authorization.user = :user)',
        $this->getEntityName(),
        McpOAuthAuthorizationInterface::class,
      ))
      ->setParameter('now', $now)
      ->setParameter('user', $user->getId())
      ->execute();

    return \is_int($revoked) ? $revoked : 0;
  }
}
