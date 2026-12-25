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
use Austral\McpBundle\Entity\Interfaces\McpOAuthCodeInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthTokenInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;

/**
 * Austral Mcp OAuth Authorization Repository.
 *
 * @extends EntityRepository<McpOAuthAuthorizationInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class McpOAuthAuthorizationRepository extends EntityRepository
{
  /**
   * selectByUser
   *
   * @param UserInterface|null $user Every authorization when null
   *
   * @return list<McpOAuthAuthorizationInterface> With their client and their user, the last created first
   */
  public function selectByUser(?UserInterface $user = null): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->addSelect('client', 'user')
      ->innerJoin('root.client', 'client')
      ->innerJoin('root.user', 'user')
      ->orderBy('root.createdAt', 'DESC');
    if (null !== $user)
    {
      $queryBuilder->where('root.user = :user')->setParameter('user', $user->getId());
    }

    /** @var list<McpOAuthAuthorizationInterface> $authorizations */
    $authorizations = $queryBuilder->getQuery()->getResult();

    return $authorizations;
  }

  /**
   * deleteDead
   * Deletes the authorizations that are revoked or have neither a code nor a token left (their refresh tokens
   * expired). Their codes and tokens must be deleted before (McpOAuthCodeRepository::deletePurgeable(),
   * McpOAuthTokenRepository::deletePurgeable()).
   *
   * @return int Number of authorizations deleted
   */
  public function deleteDead(): int
  {
    $deleted = $this->getEntityManager()
      ->createQuery(\sprintf(
        'DELETE FROM %s authorization WHERE authorization.revokedAt IS NOT NULL OR (NOT EXISTS (SELECT code.id FROM %s code WHERE IDENTITY(code.authorization) = authorization.id) AND NOT EXISTS (SELECT token.id FROM %s token WHERE IDENTITY(token.authorization) = authorization.id))',
        $this->getEntityName(),
        McpOAuthCodeInterface::class,
        McpOAuthTokenInterface::class,
      ))
      ->execute();

    return \is_int($deleted) ? $deleted : 0;
  }

  /**
   * revokeByUser
   * Revokes every authorization of a user not revoked yet: its codes are refused too. Its tokens are
   * revoked by McpOAuthTokenRepository::revokeByUser().
   *
   * @param UserInterface      $user
   * @param \DateTimeImmutable $now
   *
   * @return int Number of authorizations revoked
   */
  public function revokeByUser(UserInterface $user, \DateTimeImmutable $now): int
  {
    $revoked = $this->getEntityManager()
      ->createQuery(\sprintf('UPDATE %s authorization SET authorization.revokedAt = :now WHERE authorization.user = :user AND authorization.revokedAt IS NULL', $this->getEntityName()))
      ->setParameter('now', $now)
      ->setParameter('user', $user->getId())
      ->execute();

    return \is_int($revoked) ? $revoked : 0;
  }
}
