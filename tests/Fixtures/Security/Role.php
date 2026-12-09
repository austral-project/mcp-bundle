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

namespace Austral\McpBundle\Tests\Fixtures\Security;

use Austral\SecurityBundle\Entity\Role as BaseRole;
use Austral\SecurityBundle\Repository\RoleRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Role of the tests.
 *
 * Role of security-bundle, for the test application.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_security_role')]
#[ORM\Entity(repositoryClass: RoleRepository::class)]
class Role extends BaseRole
{
}
