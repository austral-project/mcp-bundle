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

namespace Austral\McpBundle\Tests\Fixtures\Entity;

use Austral\McpBundle\Entity\McpAccessToken as BaseMcpAccessToken;
use Austral\McpBundle\Repository\McpAccessTokenRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Mcp Access Token of the tests.
 *
 * Access token of the test application, as the skeleton of the recipe.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_mcp_access_token')]
#[ORM\Entity(repositoryClass: McpAccessTokenRepository::class)]
class McpAccessToken extends BaseMcpAccessToken
{
}
