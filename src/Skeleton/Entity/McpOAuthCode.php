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

use Austral\McpBundle\Entity\McpOAuthCode as BaseMcpOAuthCode;
use Austral\McpBundle\Repository\McpOAuthCodeRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Mcp OAuth Code Entity.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'austral_mcp_oauth_code')]
#[ORM\Index(name: 'austral_mcp_oauth_code_authorization', columns: ['authorization_id'])]
#[ORM\Entity(repositoryClass: McpOAuthCodeRepository::class)]
class McpOAuthCode extends BaseMcpOAuthCode
{
}
