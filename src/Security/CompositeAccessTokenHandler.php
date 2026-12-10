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

use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\OAuth\OAuthTokenGenerator;
use Austral\McpBundle\OAuth\Scope;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Austral Composite Access Token Handler.
 *
 * The token_handler of the authenticator "access_token" of the firewall of the MCP server (security.yaml of the
 * application, alias austral.mcp.token_handler, see the recipe): the prefix of the token tells who checks it.
 *
 *   - a personal access token (AccessTokenGenerator::PREFIX): AccessTokenHandler; the request has every scope;
 *   - an OAuth access token (OAuthTokenGenerator::PREFIX_ACCESS), when OAuth is enabled: OAuthAccessTokenHandler;
 *     the request has the scopes of the token;
 *   - any other token is refused, as an unknown token.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CompositeAccessTokenHandler implements AccessTokenHandlerInterface
{
  /**
   * CompositeAccessTokenHandler constructor
   *
   * @param AccessTokenHandler      $personal
   * @param OAuthAccessTokenHandler $oauth
   * @param OAuthEndpoints          $endpoints
   * @param RequestStack            $requestStack
   */
  public function __construct(
    private readonly AccessTokenHandler $personal,
    private readonly OAuthAccessTokenHandler $oauth,
    private readonly OAuthEndpoints $endpoints,
    private readonly RequestStack $requestStack,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @throws BadCredentialsException when the token is neither a personal nor an OAuth access token (OAuth enabled)
   */
  public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
  {
    if (str_starts_with($accessToken, AccessTokenGenerator::PREFIX))
    {
      $badge = $this->personal->getUserBadgeFrom($accessToken);
      $this->requestStack->getMainRequest()?->attributes->set(Scope::ATTRIBUTE, Scope::RESOURCE);

      return $badge;
    }
    if ($this->endpoints->isEnabled() && str_starts_with($accessToken, OAuthTokenGenerator::PREFIX_ACCESS))
    {
      return $this->oauth->getUserBadgeFrom($accessToken);
    }

    throw new BadCredentialsException('Invalid access token.');
  }
}
