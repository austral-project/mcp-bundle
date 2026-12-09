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

use Austral\SecurityBundle\Entity\Group as BaseGroup;
use Austral\SecurityBundle\Repository\GroupRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Group of the tests.
 *
 * Group of security-bundle, for the test application.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_security_group')]
#[ORM\Entity(repositoryClass: GroupRepository::class)]
class Group extends BaseGroup
{
}
