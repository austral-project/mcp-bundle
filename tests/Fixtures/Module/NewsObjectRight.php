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

namespace Austral\McpBundle\Tests\Fixtures\Module;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Austral\McpBundle\Tests\Fixtures\Entity\News;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral News Object Right of the tests.
 *
 * Rule of the rights by object of the module "news": the news "Other…" are outside the queries, "Locked…" are only seen.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class NewsObjectRight implements ObjectRightRuleInterface
{
  public const string OTHER = 'Other';
  public const string LOCKED = 'Locked';

  /**
   * {@inheritDoc}
   */
  public function restrict(Module $module, QueryBuilder $queryBuilder, string $rootAlias, string $context): void
  {
    $queryBuilder->andWhere("{$rootAlias}.title NOT LIKE :test_object_right")->setParameter('test_object_right', self::OTHER.'%');
  }

  /**
   * {@inheritDoc}
   */
  public function isGranted(Module $module, string $action, object $object): bool
  {
    $title = $object instanceof News ? (string) $object->getTitle() : self::OTHER;

    return !str_starts_with($title, self::OTHER) && (ModuleAction::LIST === $action || !str_starts_with($title, self::LOCKED));
  }
}
