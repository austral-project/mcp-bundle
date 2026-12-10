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

namespace App\Entity\Austral\McpBundle;

use Austral\McpBundle\Entity\McpOAuthToken as BaseMcpOAuthToken;
use Austral\McpBundle\Repository\McpOAuthTokenRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Mcp OAuth Token Entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_mcp_oauth_token')]
#[ORM\Index(name: 'austral_mcp_oauth_token_authorization', columns: ['authorization_id'])]
#[ORM\Entity(repositoryClass: McpOAuthTokenRepository::class)]
class McpOAuthToken extends BaseMcpOAuthToken
{
}
