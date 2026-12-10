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

namespace Austral\McpBundle\OAuth;

use Austral\McpBundle\EntityManager\McpOAuthAuthorizationEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthClientEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthCodeEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthTokenEntityManager;
use Psr\Clock\ClockInterface;

/**
 * Austral OAuth Purger.
 *
 * Deletes what the authorization server no longer needs (command austral:mcp:oauth:purge), in this order:
 *
 *   1. the codes and the tokens expired (a used code or a rotated refresh token is kept until it expires, to detect
 *      its reuse), and those of the authorizations revoked;
 *   2. the authorizations revoked, and those that have neither a code nor a token left (their refresh tokens expired):
 *      they are no longer connected;
 *   3. the clients registered dynamically without any authorization and not used for
 *      austral_mcp.oauth.purge.unused_client_days days (a client of the AI registers itself again when needed).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthPurger
{
  /**
   * OAuthPurger constructor
   *
   * @param McpOAuthClientEntityManager        $clients
   * @param McpOAuthAuthorizationEntityManager $authorizations
   * @param McpOAuthCodeEntityManager          $codes
   * @param McpOAuthTokenEntityManager         $tokens
   * @param int                                $unusedClientDays
   * @param ClockInterface|null                $clock
   */
  public function __construct(
    private readonly McpOAuthClientEntityManager $clients,
    private readonly McpOAuthAuthorizationEntityManager $authorizations,
    private readonly McpOAuthCodeEntityManager $codes,
    private readonly McpOAuthTokenEntityManager $tokens,
    private readonly int $unusedClientDays = 30,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * purge
   *
   * @return array{codes: int, tokens: int, authorizations: int, clients: int} Number of rows deleted
   *
   * @throws \LogicException when a repository is not the repository of the bundle
   */
  public function purge(): array
  {
    $now = $this->clock?->now() ?? new \DateTimeImmutable();
    $codes = $this->codes->getRepository() ?? throw new \LogicException('The repository of the OAuth codes is not McpOAuthCodeRepository.');
    $tokens = $this->tokens->getRepository() ?? throw new \LogicException('The repository of the OAuth tokens is not McpOAuthTokenRepository.');
    $authorizations = $this->authorizations->getRepository() ?? throw new \LogicException('The repository of the OAuth authorizations is not McpOAuthAuthorizationRepository.');
    $clients = $this->clients->getRepository() ?? throw new \LogicException('The repository of the OAuth clients is not McpOAuthClientRepository.');

    $result = [
      'codes' => $codes->deletePurgeable($now),
      'tokens' => $tokens->deletePurgeable($now),
    ];
    $result['authorizations'] = $authorizations->deleteDead();
    $result['clients'] = $clients->deleteUnused($now->modify(\sprintf('-%d days', $this->unusedClientDays)));

    return $result;
  }
}
