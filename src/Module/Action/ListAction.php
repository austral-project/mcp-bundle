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

namespace Austral\McpBundle\Module\Action;

use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\EntityQuery;
use Austral\AdminBundle\Page\ListPage;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\McpBundle\Module\EntityLanguage;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Module\ModuleContext;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Schema\ExposedField;
use Austral\McpBundle\Tool\RegisteredTool;
use Austral\McpBundle\Translation\McpTranslator;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;

/**
 * Austral List Action.
 *
 * The tool <module>_list: the entities of the module, paginated, read with the queries of the admin (its
 * restrictions apply), with a simple search in the text fields exposed by the module. Each entity is given by its
 * id and its label, the tool <module>_get reads its fields: the description of the tool points to it only when it
 * is given to the user (action "get" enabled and right "edit" of the admin module). Needs the right "list" of the
 * admin module. For a
 * translated module, the argument "language" chooses the language of the labels (an entity without a translation
 * in it is given in its default language, see EntityLanguage) and each entity gives the language of its label and
 * the languages of its translations; the search stays on the fields of the entity itself, not on its translations.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListAction
{
  /**
   * Entities by page when the AI does not give a limit.
   */
  public const int DEFAULT_LIMIT = 20;

  /**
   * Entities by page, at most.
   */
  public const int MAX_LIMIT = 100;

  /**
   * Characters of the search, at most.
   */
  public const int SEARCH_MAX_LENGTH = 255;

  /**
   * Escape character of the LIKE of the search: "!" rather than a backslash, which MySQL reads as the escape of
   * the closing quote of the literal of ESCAPE.
   */
  private const string LIKE_ESCAPE = '!';

  /**
   * ListAction constructor
   *
   * @param ModuleEntities $entities
   * @param EntityLanguage $language
   * @param McpTranslator  $translator
   */
  public function __construct(
    private readonly ModuleEntities $entities,
    private readonly EntityLanguage $language,
    private readonly McpTranslator $translator,
  ) {
  }

  /**
   * create
   *
   * @param ModuleContext $context
   *
   * @return RegisteredTool|null Null when the user cannot list the module
   */
  public function create(ModuleContext $context): ?RegisteredTool
  {
    if (!$context->getModule()->isGranted(ModuleAction::LIST))
    {
      return null;
    }
    $parameters = [
      '%module%' => $context->getLabel(),
      '%get%' => $context->getToolName(McpModuleDefinition::ACTION_GET),
    ];
    $properties = [
      'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => $this->translator->trans('mcp.tools.list.page')],
      'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'default' => self::DEFAULT_LIMIT, 'description' => $this->translator->trans('mcp.tools.list.limit')],
      'search' => ['type' => 'string', 'maxLength' => self::SEARCH_MAX_LENGTH, 'description' => $this->translator->trans('mcp.tools.list.search')],
    ];
    $description = $this->translator->trans('mcp.tools.list.description', $parameters);
    // The tool <module>_get only exists with the action "get" and the right "edit" (GetAction): no pointer to a tool
    // the AI does not have
    if ($context->getDefinition()->hasAction(McpModuleDefinition::ACTION_GET) && $context->getModule()->isGranted(ModuleAction::EDIT))
    {
      $description .= ' '.$this->translator->trans('mcp.tools.list.description_get', $parameters);
    }
    if ($context->isTranslated())
    {
      $properties[EntityLanguage::ARGUMENT] = $this->language->argumentSchema('mcp.tools.list.language', $parameters);
      $description .= ' '.$this->translator->trans('mcp.tools.list.description_translated', $parameters);
    }
    $definition = new Tool(
      $context->getToolName(McpModuleDefinition::ACTION_LIST),
      $this->translator->trans('mcp.tools.list.title', $parameters),
      [
        'type' => 'object',
        'properties' => $properties,
        'additionalProperties' => false,
      ],
      trim($description.' '.$context->getDescription()),
      new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
    );

    return new RegisteredTool($definition, fn (array $arguments): array => $this->execute($context, $arguments));
  }

  /**
   * execute
   *
   * @param ModuleContext        $context
   * @param array<string, mixed> $arguments
   *
   * @return array<string, mixed>
   */
  private function execute(ModuleContext $context, array $arguments): array
  {
    $page = max(1, \is_int($arguments['page'] ?? null) ? $arguments['page'] : 1);
    $limit = min(self::MAX_LIMIT, max(1, \is_int($arguments['limit'] ?? null) ? $arguments['limit'] : self::DEFAULT_LIMIT));
    $search = \is_string($arguments['search'] ?? null) ? trim(mb_substr($arguments['search'], 0, self::SEARCH_MAX_LENGTH)) : '';

    $module = $context->getModule();
    $queryBuilder = $this->entities->getQuery()->queryBuilder($module, $context->getRequest(), QueryAdminEvent::CONTEXT_LIST);
    $identifier = $this->entities->getQuery()->identifier($module);
    if ('' !== $search)
    {
      $this->applySearch($context, $queryBuilder, $identifier, $search);
    }
    // The order of the list of the admin, the identifier last: no entity twice nor missing from one page to the next
    ListPage::defaultOrder($queryBuilder, $module);
    $queryBuilder->setFirstResult(($page - 1) * $limit)->setMaxResults($limit);

    $paginator = new Paginator($queryBuilder->getQuery());
    $requested = $context->isTranslated() ? EntityLanguage::requested($arguments) : null;
    $items = [];
    foreach ($paginator as $object)
    {
      if (!\is_object($object))
      {
        continue;
      }
      if (!$context->isTranslated() || !$object instanceof TranslateMasterInterface)
      {
        $items[] = ['id' => $this->entities->identifier($context, $object), 'label' => $this->entities->label($object)];
        continue;
      }
      $language = $this->language->preferred($object, $requested);
      if (null !== $language)
      {
        $object->setCurrentLanguage($language);
      }
      $items[] = [
        'id' => $this->entities->identifier($context, $object),
        'label' => $this->entities->label($object),
        'language' => $language,
        'languages' => EntityLanguage::languages($object),
      ];
    }
    $total = \count($paginator);

    return [
      'items' => $items,
      'page' => $page,
      'limit' => $limit,
      'total' => $total,
      'pages' => (int) ceil($total / $limit),
    ];
  }

  /**
   * applySearch
   * The simple search: the id, and the text fields (not the wysiwyg ones) exposed by the module (case insensitive; "%" and
   * "_" in the text are searched as such, not as wildcards).
   *
   * @param ModuleContext $context
   * @param QueryBuilder  $queryBuilder
   * @param string        $identifier   Field of the identifier
   * @param string        $search       Text searched, not empty
   *
   * @return void
   */
  private function applySearch(ModuleContext $context, QueryBuilder $queryBuilder, string $identifier, string $search): void
  {
    $root = EntityQuery::ROOT_ALIAS;
    $metadata = $context->getModule()->getEntityManager()->getClassMetadata();
    $conditions = $queryBuilder->expr()->orX();
    // The id is searched too; a numeric id only with digits (PostgreSQL refuses to compare a text to a number).
    $numericId = \in_array($metadata?->getTypeOfField($identifier), ['integer', 'smallint', 'bigint'], true);
    if (!$numericId || ctype_digit($search))
    {
      $conditions->add($queryBuilder->expr()->eq("{$root}.{$identifier}", ':austral_mcp_id'));
      $queryBuilder->setParameter('austral_mcp_id', $search);
    }
    $searchable = array_filter(
      $this->entities->fields($context, $this->entities->form($context)),
      static fn (ExposedField $field): bool => $field->isSearchable() && null !== $metadata && $metadata->hasField($field->getName()),
    );
    foreach (array_keys($searchable) as $name)
    {
      $conditions->add("LOWER({$root}.{$name}) LIKE :austral_mcp_search ESCAPE '".self::LIKE_ESCAPE."'");
    }
    if ([] !== $searchable)
    {
      $escaped = strtr(mb_strtolower($search), [self::LIKE_ESCAPE => self::LIKE_ESCAPE.self::LIKE_ESCAPE, '%' => self::LIKE_ESCAPE.'%', '_' => self::LIKE_ESCAPE.'_']);
      $queryBuilder->setParameter('austral_mcp_search', "%{$escaped}%");
    }
    // Nothing to search in: no result rather than every entity.
    $queryBuilder->andWhere($conditions->count() > 0 ? $conditions : '1 = 0');
  }
}
