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
use Austral\McpBundle\Entity\Interfaces\McpAccessTokenInterface;
use Psr\Clock\ClockInterface;

/**
 * Austral Access Token Admin.
 *
 * Module mcp/tokens of admin-bundle: the personal access tokens of every user, read only (the module has no other
 * action than its list, see austral_admin.yaml). Each user creates and revokes his own tokens in "my account"
 * (AccountPageListener). The columns: user, name, prefix, dates and state; never the token nor its hash.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccessTokenAdmin extends Admin
{
  public const string STATE_ACTIVE = 'active';

  public const string STATE_EXPIRED = 'expired';

  public const string STATE_REVOKED = 'revoked';

  /**
   * Format of the dates of the list.
   */
  public const string DATE_FORMAT = 'Y-m-d H:i';

  /**
   * AccessTokenAdmin constructor
   *
   * @param ClockInterface|null $clock
   */
  public function __construct(
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * state
   * State of a token: revoked, expired or active.
   *
   * @param McpAccessTokenInterface $token
   * @param \DateTimeImmutable      $now
   *
   * @return string One of the STATE_* constants
   */
  public static function state(McpAccessTokenInterface $token, \DateTimeImmutable $now): string
  {
    if (null !== $token->getRevokedAt())
    {
      return self::STATE_REVOKED;
    }

    return $token->getExpiresAt() <= $now ? self::STATE_EXPIRED : self::STATE_ACTIVE;
  }

  /**
   * user
   * User of a token, as shown in the list.
   *
   * @param McpAccessTokenInterface $token
   *
   * @return string
   */
  public static function user(McpAccessTokenInterface $token): string
  {
    $user = $token->getUser();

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
      ->addSelect('austral_mcp_user')
      ->innerJoin("{$alias}.user", 'austral_mcp_user');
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
    $now = $this->clock?->now() ?? new \DateTimeImmutable();
    $event->getMapper()
      ->setOptions(['row_header' => 'name'])
      ->add(new ValueColumn('user', [
        'label' => 'mcp.tokens.fields.user',
        'getter' => self::user(...),
      ]))
      ->add(new ValueColumn('name', ['label' => 'mcp.tokens.fields.name']))
      ->add(new ValueColumn('tokenPrefix', [
        'label' => 'mcp.tokens.fields.prefix',
        'format' => static fn (mixed $prefix): string => (\is_string($prefix) ? $prefix : '').'…',
      ]))
      ->add(new DateColumn('createdAt', ['label' => 'mcp.tokens.fields.createdAt', 'date_format' => self::DATE_FORMAT]))
      ->add(new DateColumn('expiresAt', ['label' => 'mcp.tokens.fields.expiresAt', 'date_format' => self::DATE_FORMAT]))
      ->add(new DateColumn('lastUsedAt', ['label' => 'mcp.tokens.fields.lastUsedAt', 'date_format' => self::DATE_FORMAT]))
      ->add(new ValueColumn('state', [
        'label' => 'mcp.tokens.fields.state',
        'getter' => static fn (McpAccessTokenInterface $token): string => 'mcp.tokens.states.'.self::state($token, $now),
        'translate_value' => true,
      ]));
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['label' => 'mcp.tokens.fields.search', 'properties' => ['name', 'tokenPrefix']]));
  }
}
