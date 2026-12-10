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

use Austral\McpBundle\Entity\Interfaces\McpOAuthTokenInterface;
use Austral\McpBundle\EntityManager\McpOAuthAuthorizationEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthTokenEntityManager;
use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\OAuth\OAuthTokenGenerator;
use Austral\McpBundle\OAuth\Scope;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Austral OAuth Access Token Handler.
 *
 * The user of an OAuth access token (OAuthTokenGenerator::PREFIX_ACCESS), called by the CompositeAccessTokenHandler.
 * The token is refused, with the same error, when it is unknown, expired or revoked, when its authorization is
 * revoked, and when it was not issued for this MCP server: its audience (the resource of its authorization) must be
 * the URL of the MCP server on the host of the request (RFC 8707, MCP: the server only accepts the tokens issued
 * for it). The user is the user of the authorization, never loaded again by its identifier; the user checker of the
 * firewall refuses an inactive user. The scopes of the token become the scopes of the request (Scope::ATTRIBUTE).
 * The date of the last use of the authorization is saved at most once a minute.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthAccessTokenHandler implements AccessTokenHandlerInterface
{
  /**
   * Seconds between two saves of the date of the last use.
   */
  public const int LAST_USE_DELAY = 60;

  /**
   * OAuthAccessTokenHandler constructor
   *
   * @param McpOAuthTokenEntityManager         $tokens
   * @param McpOAuthAuthorizationEntityManager $authorizations
   * @param OAuthTokenGenerator                $generator
   * @param OAuthEndpoints                     $endpoints
   * @param RequestStack                       $requestStack
   * @param ClockInterface|null                $clock
   */
  public function __construct(
    private readonly McpOAuthTokenEntityManager $tokens,
    private readonly McpOAuthAuthorizationEntityManager $authorizations,
    private readonly OAuthTokenGenerator $generator,
    private readonly OAuthEndpoints $endpoints,
    private readonly RequestStack $requestStack,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @throws BadCredentialsException when the token is not valid for this MCP server
   */
  public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
  {
    $request = $this->requestStack->getMainRequest();
    if (null === $request || !$this->endpoints->isAvailable($request) || !$this->generator->isWellFormed($accessToken, OAuthTokenGenerator::PREFIX_ACCESS))
    {
      throw new BadCredentialsException('Invalid access token.');
    }
    $now = $this->clock?->now() ?? new \DateTimeImmutable();
    $token = $this->tokens->getRepository()?->retrieveByHash($this->generator->hash($accessToken), McpOAuthTokenInterface::TYPE_ACCESS);
    if (null === $token || !$token->isValid($now) || !OAuthEndpoints::isSameResource($token->getAuthorization()->getResource(), $this->endpoints->resource()))
    {
      throw new BadCredentialsException('Invalid access token.');
    }

    $authorization = $token->getAuthorization();
    if (null === $authorization->getLastUsedAt() || $authorization->getLastUsedAt()->getTimestamp() + self::LAST_USE_DELAY <= $now->getTimestamp())
    {
      $authorization->setLastUsedAt($now);
      $this->authorizations->update($authorization);
    }
    $request->attributes->set(Scope::ATTRIBUTE, Scope::resourceScopes($token->getScopes()));
    $user = $authorization->getUser();

    return new UserBadge($user->getUserIdentifier(), static fn (): UserInterface => $user);
  }
}
