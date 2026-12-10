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
use Austral\McpBundle\Entity\Interfaces\McpOAuthClientInterface;

/**
 * Austral Mcp OAuth Client Repository.
 *
 * @extends EntityRepository<McpOAuthClientInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class McpOAuthClientRepository extends EntityRepository
{
  /**
   * retrieveByClientId
   *
   * @param string $clientId
   *
   * @return McpOAuthClientInterface|null
   */
  public function retrieveByClientId(string $clientId): ?McpOAuthClientInterface
  {
    $client = $this->createQueryBuilder('root')
      ->where('root.clientId = :clientId')
      ->setParameter('clientId', $clientId)
      ->getQuery()
      ->getOneOrNullResult();

    return $client instanceof McpOAuthClientInterface ? $client : null;
  }

  /**
   * deleteUnused
   * Deletes the clients registered dynamically that have no authorization and were not used since a date.
   *
   * @param \DateTimeImmutable $before
   *
   * @return int Number of clients deleted
   */
  public function deleteUnused(\DateTimeImmutable $before): int
  {
    $deleted = $this->getEntityManager()
      ->createQuery(\sprintf(
        'DELETE FROM %s client WHERE client.source = :source AND COALESCE(client.lastUsedAt, client.createdAt) < :before AND NOT EXISTS (SELECT authorization.id FROM %s authorization WHERE IDENTITY(authorization.client) = client.id)',
        $this->getEntityName(),
        McpOAuthAuthorizationInterface::class,
      ))
      ->setParameter('source', McpOAuthClientInterface::SOURCE_DCR)
      ->setParameter('before', $before)
      ->execute();

    return \is_int($deleted) ? $deleted : 0;
  }
}
