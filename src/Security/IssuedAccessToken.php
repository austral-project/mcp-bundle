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

namespace Austral\McpBundle\Security;

use Austral\McpBundle\Entity\Interfaces\McpAccessTokenInterface;

/**
 * Austral Issued Access Token.
 *
 * A token just created by the AccessTokenIssuer: the saved entity and the token itself, to show once. The token is
 * never stored; it is hidden from the dumps (var_dump, the profiler, the logs of an object).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class IssuedAccessToken
{
  /**
   * IssuedAccessToken constructor
   *
   * @param McpAccessTokenInterface $entity
   * @param string                  $token  The token itself
   */
  public function __construct(
    public McpAccessTokenInterface $entity,
    #[\SensitiveParameter] public string $token,
  ) {
  }

  /**
   * __debugInfo
   * The token is not dumped.
   *
   * @return array<string, mixed>
   */
  public function __debugInfo(): array
  {
    return ['entity' => $this->entity, 'token' => '*****'];
  }
}
