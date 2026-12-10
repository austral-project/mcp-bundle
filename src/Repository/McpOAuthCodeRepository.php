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

/**
 * Austral Mcp OAuth Code Repository.
 *
 * @extends EntityRepository<McpOAuthCodeInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class McpOAuthCodeRepository extends EntityRepository
{
  /**
   * retrieveByHash
   *
   * @param string $hash SHA-256 of the code
   *
   * @return McpOAuthCodeInterface|null With its authorization, its client and its user
   */
  public function retrieveByHash(string $hash): ?McpOAuthCodeInterface
  {
    $code = $this->createQueryBuilder('root')
      ->addSelect('authorization', 'client', 'user')
      ->innerJoin('root.authorization', 'authorization')
      ->innerJoin('authorization.client', 'client')
      ->innerJoin('authorization.user', 'user')
      ->where('root.codeHash = :hash')
      ->setParameter('hash', $hash)
      ->getQuery()
      ->getOneOrNullResult();

    return $code instanceof McpOAuthCodeInterface ? $code : null;
  }

  /**
   * markUsed
   * Marks the code used, if no other request did it before (a single UPDATE: two requests at the same time cannot
   * both use it).
   *
   * @param McpOAuthCodeInterface $code
   * @param \DateTimeImmutable    $now
   *
   * @return bool False when it was already used
   */
  public function markUsed(McpOAuthCodeInterface $code, \DateTimeImmutable $now): bool
  {
    $updated = $this->getEntityManager()
      ->createQuery(\sprintf('UPDATE %s code SET code.usedAt = :now WHERE code.id = :id AND code.usedAt IS NULL', $this->getEntityName()))
      ->setParameter('now', $now)
      ->setParameter('id', $code->getId())
      ->execute();
    if (1 !== $updated)
    {
      return false;
    }
    $code->setUsedAt($now);

    return true;
  }

  /**
   * deletePurgeable
   * Deletes the codes expired (a used code is kept until then: a second use revokes its authorization) and the
   * codes of the authorizations revoked.
   *
   * @param \DateTimeImmutable $now
   *
   * @return int Number of codes deleted
   */
  public function deletePurgeable(\DateTimeImmutable $now): int
  {
    $deleted = $this->getEntityManager()
      ->createQuery(\sprintf(
        'DELETE FROM %s code WHERE code.expiresAt < :now OR IDENTITY(code.authorization) IN (SELECT authorization.id FROM %s authorization WHERE authorization.revokedAt IS NOT NULL)',
        $this->getEntityName(),
        McpOAuthAuthorizationInterface::class,
      ))
      ->setParameter('now', $now)
      ->execute();

    return \is_int($deleted) ? $deleted : 0;
  }
}
