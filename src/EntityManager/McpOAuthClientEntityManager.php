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

namespace Austral\McpBundle\EntityManager;

use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\McpBundle\Repository\McpOAuthClientRepository;

/**
 * Austral Mcp OAuth Client Entity Manager.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityManager<object>
 */
class McpOAuthClientEntityManager extends EntityManager
{
  /**
   * {@inheritDoc}
   */
  public function getRepository(?string $entity = null): ?McpOAuthClientRepository
  {
    return $this->repository instanceof McpOAuthClientRepository ? $this->repository : null;
  }
}
