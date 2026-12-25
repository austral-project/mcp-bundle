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

use Austral\AdminBundle\Module\ModuleAction;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\EntityLanguage;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Module\ModuleContext;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Tool\RegisteredTool;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;

/**
 * Austral Get Action.
 *
 * The tool <module>_get: the fields of an entity exposed by the module, those of the form of the admin module
 * (less the excluded ones). Needs the right "edit" of the admin module: the admin shows these fields only in the
 * form of an entity. For a translated module, the argument "language" chooses the translation read (an existing
 * one; by default the language of the user when the entity has it, else its reference translation) and the result
 * gives the language read and the languages of the entity (EntityLanguage).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class GetAction
{
  /**
   * GetAction constructor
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
   * @return RegisteredTool|null Null when the user cannot open the entities of the module
   */
  public function create(ModuleContext $context): ?RegisteredTool
  {
    if (!$context->getModule()->isGranted(ModuleAction::EDIT))
    {
      return null;
    }
    $parameters = [
      '%module%' => $context->getLabel(),
      '%list%' => $context->getToolName(McpModuleDefinition::ACTION_LIST),
    ];
    $properties = ModuleEntities::properties($this->entities->fields($context, $this->entities->form($context)));
    $translated = $context->isTranslated();
    $input = ['id' => ['type' => 'string', 'description' => $this->translator->trans('mcp.tools.get.id', $parameters)]];
    $output = ['id' => ['type' => 'string'], 'label' => ['type' => 'string']];
    if ($translated)
    {
      $input[EntityLanguage::ARGUMENT] = $this->language->argumentSchema('mcp.tools.get.language', $parameters);
      $output['language'] = ['type' => ['string', 'null']];
      $output['languages'] = ['type' => 'array', 'items' => ['type' => 'string']];
    }
    $output['fields'] = ['type' => 'object', 'properties' => [] !== $properties ? $properties : new \stdClass()];
    $description = $this->translator->trans('mcp.tools.get.description', $parameters);
    if ($translated)
    {
      $description .= ' '.$this->translator->trans('mcp.tools.get.description_translated', $parameters);
    }
    $definition = new Tool(
      $context->getToolName(McpModuleDefinition::ACTION_GET),
      $this->translator->trans('mcp.tools.get.title', $parameters),
      [
        'type' => 'object',
        'properties' => $input,
        'required' => ['id'],
        'additionalProperties' => false,
      ],
      trim($description.' '.$context->getDescription()),
      new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
      outputSchema: [
        'type' => 'object',
        'properties' => $output,
        'required' => $translated ? ['id', 'label', 'language', 'languages', 'fields'] : ['id', 'label', 'fields'],
      ],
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
   *
   * @throws McpToolException when the entity does not exist or has no translation in the language requested
   */
  private function execute(ModuleContext $context, array $arguments): array
  {
    $object = $this->entities->find($context, \is_string($arguments['id'] ?? null) ? $arguments['id'] : '', ModuleAction::EDIT);
    if ($context->isTranslated() && $object instanceof TranslateMasterInterface)
    {
      $context = EntityLanguage::apply($context, $object, $this->language->resolve($object, EntityLanguage::requested($arguments)));
    }
    $form = $this->entities->form($context, $object);

    return $this->entities->output($context, $object, $this->entities->values($this->entities->fields($context, $form), $form));
  }
}
