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

namespace Austral\McpBundle\Bridge\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\McpBundle\Entity\Interfaces\McpOAuthAuthorizationInterface;
use Austral\McpBundle\OAuth\RedirectUriPolicy;
use Austral\McpBundle\OAuth\Scope;

/**
 * Austral OAuth Authorization Admin.
 *
 * Module mcp/applications of admin-bundle: the OAuth authorizations of every user (the "connected applications"),
 * read only (the module has no other action than its list, see austral_admin.yaml). Each user revokes his own in
 * "my account" (AccountPageListener). The columns: user, application (name given by the client), host of its
 * redirect URIs, scopes, dates and state; never a code nor a token.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthAuthorizationAdmin extends Admin
{
  public const string STATE_ACTIVE = 'active';

  public const string STATE_REVOKED = 'revoked';

  /**
   * state
   *
   * @param McpOAuthAuthorizationInterface $authorization
   *
   * @return string One of the STATE_* constants
   */
  public static function state(McpOAuthAuthorizationInterface $authorization): string
  {
    return $authorization->isActive() ? self::STATE_ACTIVE : self::STATE_REVOKED;
  }

  /**
   * hosts
   * Hosts of the redirect URIs of the client of an authorization.
   *
   * @param McpOAuthAuthorizationInterface $authorization
   *
   * @return string Separated by commas
   */
  public static function hosts(McpOAuthAuthorizationInterface $authorization): string
  {
    return implode(', ', array_unique(array_map(RedirectUriPolicy::host(...), $authorization->getClient()->getRedirectUris())));
  }

  /**
   * user
   * User of an authorization, as shown in the list.
   *
   * @param McpOAuthAuthorizationInterface $authorization
   *
   * @return string
   */
  public static function user(McpOAuthAuthorizationInterface $authorization): string
  {
    $user = $authorization->getUser();

    // The name of the user (User::__toString(): his name, else his email), never his identifier (his id)
    return (string) $user;
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    $alias = $event->getRootAlias();
    $event->getQueryBuilder()
      ->addSelect('austral_mcp_user', 'austral_mcp_client')
      ->innerJoin("{$alias}.user", 'austral_mcp_user')
      ->innerJoin("{$alias}.client", 'austral_mcp_client');
    if ($event->is(QueryAdminEvent::CONTEXT_LIST))
    {
      $event->getQueryBuilder()->orderBy("{$alias}.createdAt", 'DESC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()
      ->setOptions(['row_header' => 'client'])
      ->add(new ValueColumn('user', [
        'label' => 'mcp.oauth.applications.fields.user',
        'getter' => self::user(...),
      ]))
      ->add(new ValueColumn('client', [
        'label' => 'mcp.oauth.applications.fields.application',
        'getter' => static fn (McpOAuthAuthorizationInterface $authorization): string => $authorization->getClient()->getClientName() ?? $authorization->getClient()->getClientId(),
      ]))
      ->add(new ValueColumn('hosts', [
        'label' => 'mcp.oauth.applications.fields.redirect_host',
        'getter' => self::hosts(...),
      ]))
      ->add(new ValueColumn('scopes', [
        'label' => 'mcp.oauth.applications.fields.scopes',
        'getter' => static fn (McpOAuthAuthorizationInterface $authorization): string => 'mcp.oauth.applications.rights.'.(Scope::grants($authorization->getScopes(), Scope::WRITE) ? 'write' : 'read'),
        'translate_value' => true,
      ]))
      ->add(new DateColumn('createdAt', ['label' => 'mcp.oauth.applications.fields.createdAt', 'date_format' => AccessTokenAdmin::DATE_FORMAT]))
      ->add(new DateColumn('lastUsedAt', ['label' => 'mcp.oauth.applications.fields.lastUsedAt', 'date_format' => AccessTokenAdmin::DATE_FORMAT]))
      ->add(new ValueColumn('state', [
        'label' => 'mcp.oauth.applications.fields.state',
        'getter' => static fn (McpOAuthAuthorizationInterface $authorization): string => 'mcp.oauth.applications.states.'.self::state($authorization),
        'translate_value' => true,
      ]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['label' => 'mcp.oauth.applications.fields.search', 'properties' => ['client.clientName', 'client.clientId']]));
  }
}
