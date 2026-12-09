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
use Austral\McpBundle\Entity\Interfaces\McpAccessTokenInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;

/**
 * Austral Mcp Access Token Repository.
 *
 * @extends EntityRepository<McpAccessTokenInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class McpAccessTokenRepository extends EntityRepository
{
  /**
   * retrieveByHash
   *
   * @param string $hash SHA-256 of the token
   *
   * @return McpAccessTokenInterface|null With its user
   */
  public function retrieveByHash(string $hash): ?McpAccessTokenInterface
  {
    $token = $this->createQueryBuilder('root')
      ->addSelect('user')
      ->innerJoin('root.user', 'user')
      ->where('root.tokenHash = :hash')
      ->setParameter('hash', $hash)
      ->getQuery()
      ->getOneOrNullResult();

    return $token instanceof McpAccessTokenInterface ? $token : null;
  }

  /**
   * selectByUser
   *
   * @param UserInterface|null $user Every token when null
   *
   * @return list<McpAccessTokenInterface> The last created first
   */
  public function selectByUser(?UserInterface $user = null): array
  {
    $queryBuilder = $this->createQueryBuilder('root')
      ->addSelect('user')
      ->innerJoin('root.user', 'user')
      ->orderBy('root.createdAt', 'DESC');
    if (null !== $user)
    {
      $queryBuilder->where('root.user = :user')->setParameter('user', $user->getId());
    }

    /** @var list<McpAccessTokenInterface> $tokens */
    $tokens = $queryBuilder->getQuery()->getResult();

    return $tokens;
  }
}
