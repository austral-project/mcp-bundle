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

namespace Austral\McpBundle\Tests\Fixtures\Repository;

use Austral\EntityBundle\Repository\EntityRepository;
use Austral\McpBundle\Tests\Fixtures\Entity\Page;

/**
 * Austral Page Repository of the tests.
 *
 * @extends EntityRepository<Page>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PageRepository extends EntityRepository
{
}
