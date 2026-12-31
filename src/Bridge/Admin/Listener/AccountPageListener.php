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

namespace Austral\McpBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Event\PageRenderEvent;
use Austral\McpBundle\Bridge\Admin\AccessTokenAdmin;
use Austral\McpBundle\Bridge\Admin\OAuthAuthorizationAdmin;
use Austral\McpBundle\EntityManager\McpAccessTokenEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthAuthorizationEntityManager;
use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Security\AccessTokenIssuer;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Austral Account Page Listener.
 *
 * The block "MCP tokens" of "my account" (/me of admin-bundle, AccountAdmin of security-bundle), added with
 * AdminEvents::PAGE_RENDER without changing these bundles: on the page "account", the template of the page becomes
 * TEMPLATE, which extends it (the template given by the event, an application can still override it) and adds the
 * list of the tokens of the user of the session, the form of a new token and the buttons of the revocation. The
 * forms of the block are outside of the form of the account (a form is never in a form): its fields and buttons are
 * linked to them by their attribute "form". They are sent to AccountTokenController.
 *
 * When OAuth is enabled, the block "Connected applications" too: the OAuth authorizations of the user of the session
 * (application, host of its redirect URIs, scopes, dates, state) and the buttons of their revocation, sent to
 * AccountApplicationController. Above them, how to connect an AI with OAuth: the URL of the MCP server
 * (OAuthEndpoints::resource(), on the host of the MCP server with austral_mcp.host), to copy, and the steps.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccountPageListener
{
  /**
   * Name of the page "my account" in PageRenderEvent::getPage() (AccountPage of admin-bundle).
   */
  public const string PAGE = 'account';

  /**
   * Template of "my account" with the block of the tokens.
   */
  public const string TEMPLATE = '@AustralMcp/admin/account.html.twig';

  /**
   * Variable of the template with the data of the block.
   */
  public const string VARIABLE = 'austral_mcp_tokens';

  /**
   * AccountPageListener constructor
   *
   * @param TokenStorageInterface              $tokenStorage
   * @param McpAccessTokenEntityManager        $tokens
   * @param McpOAuthAuthorizationEntityManager $authorizations
   * @param OAuthEndpoints                     $endpoints
   * @param ClockInterface|null                $clock
   */
  public function __construct(
    private readonly TokenStorageInterface $tokenStorage,
    private readonly McpAccessTokenEntityManager $tokens,
    private readonly McpOAuthAuthorizationEntityManager $authorizations,
    private readonly OAuthEndpoints $endpoints,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * onPageRender
   * Adds the block of the tokens to "my account", for an Austral user only.
   *
   * @param PageRenderEvent $event
   *
   * @return void
   */
  public function onPageRender(PageRenderEvent $event): void
  {
    if (self::PAGE !== $event->getPage())
    {
      return;
    }
    $user = $this->tokenStorage->getToken()?->getUser();
    $repository = $this->tokens->getRepository();
    if (!$user instanceof UserInterface || null === $repository)
    {
      return;
    }

    $now = $this->clock?->now() ?? new \DateTimeImmutable();
    $tokens = [];
    // The tokens of the user of the session only
    foreach ($repository->selectByUser($user) as $token)
    {
      $tokens[] = [
        'id' => $token->getId(),
        'name' => $token->getName(),
        'prefix' => $token->getTokenPrefix(),
        'createdAt' => $token->getCreatedAt(),
        'expiresAt' => $token->getExpiresAt(),
        'lastUsedAt' => $token->getLastUsedAt(),
        'revokedAt' => $token->getRevokedAt(),
        'state' => AccessTokenAdmin::state($token, $now),
      ];
    }

    $event->addVars([self::VARIABLE => [
      'parent' => $event->getTemplate(),
      'tokens' => $tokens,
      'default_days' => AccessTokenIssuer::DEFAULT_DAYS,
      'max_days' => AccessTokenIssuer::MAX_DAYS,
      'name_max_length' => AccessTokenIssuer::NAME_MAX_LENGTH,
      'date_format' => AccessTokenAdmin::DATE_FORMAT,
      'applications' => $this->applications($user),
      'server_url' => $this->serverUrl(),
    ]]);
    $event->setTemplate(self::TEMPLATE);
  }

  /**
   * applications
   * The OAuth authorizations of the user, the last created first.
   *
   * @param UserInterface $user
   *
   * @return list<array<string, mixed>>|null Null when OAuth is disabled
   */
  private function applications(UserInterface $user): ?array
  {
    if (!$this->endpoints->isEnabled())
    {
      return null;
    }
    $applications = [];
    foreach ($this->authorizations->getRepository()?->selectByUser($user) ?? [] as $authorization)
    {
      $applications[] = [
        'id' => $authorization->getId(),
        'name' => $authorization->getClient()->getClientName(),
        'hosts' => OAuthAuthorizationAdmin::hosts($authorization),
        'scopes' => Scope::resourceScopes($authorization->getScopes()),
        'createdAt' => $authorization->getCreatedAt(),
        'lastUsedAt' => $authorization->getLastUsedAt(),
        'revokedAt' => $authorization->getRevokedAt(),
        'state' => OAuthAuthorizationAdmin::state($authorization),
      ];
    }

    return $applications;
  }

  /**
   * serverUrl
   * The URL of the MCP server to give to an AI connected with OAuth: the route of the MCP server, on its host
   * (austral_mcp.host) or else on the host of the request.
   *
   * @return string|null Null when OAuth is disabled, or when the URL cannot be generated (the routes of the bundle
   *                     are not imported): the block then has no URL nor steps
   */
  private function serverUrl(): ?string
  {
    if (!$this->endpoints->isEnabled())
    {
      return null;
    }
    try
    {
      return $this->endpoints->resource();
    }
    catch (RoutingException)
    {
      return null;
    }
  }
}
