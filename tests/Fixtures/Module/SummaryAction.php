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
use Austral\McpBundle\Module\Action\McpModuleActionInterface;
use Austral\McpBundle\Module\Action\McpModuleAwareActionInterface;
use Austral\McpBundle\Module\Action\McpReadOnlyModuleActionInterface;
use Austral\McpBundle\Module\ModuleContext;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Tests\Fixtures\Entity\News;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Summary Action of the tests.
 *
 * Action "summary" given by NewsActionProvider: the title of a news, read with the variants of ModuleEntities that
 * take the module of the admin. Read only; no tool when it is not available (forModule()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SummaryAction implements McpReadOnlyModuleActionInterface, McpModuleAwareActionInterface
{
  /**
   * SummaryAction constructor
   *
   * @param ModuleEntities $entities
   * @param bool           $available   False: no tool (forModule())
   * @param string|null    $adminModule Path of the module of the admin, once known (forModule())
   */
  public function __construct(
    private readonly ModuleEntities $entities,
    private readonly bool $available = true,
    private readonly ?string $adminModule = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function forModule(ModuleContext $context): ?McpModuleActionInterface
  {
    return $this->available ? new self($this->entities, true, $context->getModule()->getPath()) : null;
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'Summary of a news.';
  }

  /**
   * {@inheritDoc}
   */
  public function getInputSchema(): array
  {
    return ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'description' => "Id of an entity of {$this->adminModule}."]], 'required' => ['id']];
  }

  /**
   * {@inheritDoc}
   */
  public function getRequiredAction(): string
  {
    return ModuleAction::LIST;
  }

  /**
   * {@inheritDoc}
   */
  public function execute(Module $module, Request $request, array $arguments): array
  {
    $news = $this->entities->findInModule($module, $request, \is_string($arguments['id'] ?? null) ? $arguments['id'] : '');

    return ['title' => $news instanceof News ? $news->getTitle() : null];
  }
}
