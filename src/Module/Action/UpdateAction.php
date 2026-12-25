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
use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Handler\FormResult;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\EntityLanguage;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Module\ModuleContext;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Sanitizer\WysiwygSanitizer;
use Austral\McpBundle\Tool\RegisteredTool;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Update Action.
 *
 * The tool <module>_update: changes some fields of an entity, as the form of the admin does. Only the fields sent
 * are submitted (PATCH: the others keep their value), only the fields exposed by the module are accepted, the HTML
 * of the wysiwyg fields is cleaned on the server. The form of the admin module validates them (its constraints),
 * the events of form-bundle are dispatched, FormPage of admin-bundle saves the entity (the events FORM_SAVE_BEFORE and
 * FORM_SAVE_AFTER of the admin, the entity manager of the module). Needs the right "edit" of the admin module.
 * For a translated module, the argument "language" chooses the translation changed: only an existing translation
 * is accepted (by default the language of the user when the entity has it, else its reference translation), the
 * language is applied to the module and to the entity before the form is built (EntityLanguage), and the save is
 * checked: values written outside of a saved translation are an internal error, never a success.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class UpdateAction
{
  /**
   * UpdateAction constructor
   *
   * @param ModuleEntities   $entities
   * @param EntityLanguage   $language
   * @param FormHandler      $formHandler
   * @param WysiwygSanitizer $sanitizer
   * @param McpTranslator    $translator
   */
  public function __construct(
    private readonly ModuleEntities $entities,
    private readonly EntityLanguage $language,
    private readonly FormHandler $formHandler,
    private readonly WysiwygSanitizer $sanitizer,
    private readonly McpTranslator $translator,
  ) {
  }

  /**
   * create
   *
   * @param ModuleContext $context
   *
   * @return RegisteredTool|null Null when the user cannot change the entities of the module or nothing is exposed
   */
  public function create(ModuleContext $context): ?RegisteredTool
  {
    if (!$context->getModule()->isGranted(ModuleAction::EDIT))
    {
      return null;
    }
    $properties = ModuleEntities::properties($this->entities->fields($context, $this->entities->form($context)));
    if ([] === $properties)
    {
      return null;
    }
    $parameters = [
      '%module%' => $context->getLabel(),
      '%get%' => $context->getToolName(McpModuleDefinition::ACTION_GET),
    ];
    $input = [
      'id' => ['type' => 'string', 'description' => $this->translator->trans('mcp.tools.update.id', $parameters)],
    ];
    $description = $this->translator->trans('mcp.tools.update.description', $parameters);
    if ($context->isTranslated())
    {
      $input[EntityLanguage::ARGUMENT] = $this->language->argumentSchema('mcp.tools.update.language', $parameters);
      $description .= ' '.$this->translator->trans('mcp.tools.update.description_translated', $parameters);
    }
    $input['fields'] = [
      'type' => 'object',
      'description' => $this->translator->trans('mcp.tools.update.fields', $parameters),
      'properties' => $properties,
      'additionalProperties' => false,
      'minProperties' => 1,
    ];
    $definition = new Tool(
      $context->getToolName(McpModuleDefinition::ACTION_UPDATE),
      $this->translator->trans('mcp.tools.update.title', $parameters),
      [
        'type' => 'object',
        'properties' => $input,
        'required' => ['id', 'fields'],
        'additionalProperties' => false,
      ],
      trim($description.' '.$context->getDescription()),
      new ToolAnnotations(readOnlyHint: false, destructiveHint: true, idempotentHint: true, openWorldHint: false),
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
   * @throws McpToolException when a field is not exposed, the form is not valid or the language has no translation
   * @throws \LogicException  when the form was not submitted, or the values were not written into a saved
   *                          translation of a translated entity
   */
  private function execute(ModuleContext $context, array $arguments): array
  {
    $object = $this->entities->find($context, \is_string($arguments['id'] ?? null) ? $arguments['id'] : '', ModuleAction::EDIT);
    $language = null;
    if ($context->isTranslated() && $object instanceof TranslateMasterInterface)
    {
      // Before anything is submitted: only an existing translation is changed.
      $language = $this->language->resolve($object, EntityLanguage::requested($arguments))
        ?? throw new McpToolException('mcp.errors.no_translation', ['%language%' => '', '%languages%' => '']);
      $context = EntityLanguage::apply($context, $object, $language);
    }
    $form = $this->entities->form($context, $object);
    $fields = $this->entities->fields($context, $form);

    $data = [];
    foreach (\is_array($arguments['fields'] ?? null) ? $arguments['fields'] : [] as $name => $value)
    {
      $name = (string) $name;
      if (!isset($fields[$name]))
      {
        throw new McpToolException('mcp.errors.unknown_field', ['%field%' => $name]);
      }
      $data[$name] = $fields[$name]->toSubmitted($value, $this->sanitizer);
    }
    if ([] === $data)
    {
      throw new McpToolException('mcp.errors.nothing_to_update');
    }

    $result = $this->formHandler->process($form, $this->submission($context->getRequest(), $form, $data), function (FormInterface $form) use ($context, $object, $language): void {
      if (null !== $language)
      {
        try
        {
          // Before the save: values outside of a saved translation would be lost, nothing is saved.
          EntityLanguage::assertInTranslation($object, $language);
        }
        catch (\LogicException $exception)
        {
          if ($object instanceof EntityInterface)
          {
            $context->getModule()->getEntityManager()->refresh($object);
          }
          throw $exception;
        }
      }
      $this->entities->save($context, $form, $object);
    });
    if (FormResult::STATUS_INVALID === $result->getStatus())
    {
      // The form wrote the values into the entity: they are reloaded, a later flush of the request saves nothing.
      if ($object instanceof EntityInterface)
      {
        $context->getModule()->getEntityManager()->refresh($object);
      }
      throw new McpToolException('mcp.errors.invalid', [], ['errors' => $this->errors($form)]);
    }
    if (!$result->isSaved())
    {
      throw new \LogicException(\sprintf('The form of the MCP module "%s" was not submitted.', $context->getDefinition()->getName()));
    }
    if (null !== $language)
    {
      // After the save: the translation saved is the one of the language (never a success otherwise).
      EntityLanguage::assertInTranslation($object, $language);
    }

    return $this->entities->output($context, $object, $this->entities->values($fields, $form));
  }

  /**
   * submission
   * Request read by the form (FormHandler::process()): the values of the fields, method PATCH; the rest is the
   * request of the MCP call.
   *
   * @param Request              $request
   * @param FormInterface<mixed> $form
   * @param array<string, mixed> $data
   *
   * @return Request
   */
  private function submission(Request $request, FormInterface $form, array $data): Request
  {
    $submission = $request->duplicate([], [$form->getName() => $data], null, null, []);
    $submission->setMethod(ModuleEntities::FORM_METHOD);

    return $submission;
  }

  /**
   * errors
   * Messages of the validation (translated by the validator), by field; "_form" for the errors of the form.
   *
   * @param FormInterface<mixed> $form
   *
   * @return array<string, list<string>>
   */
  private function errors(FormInterface $form): array
  {
    $errors = [];
    foreach ($form->getErrors(true) as $error)
    {
      $origin = $error->getOrigin();
      $name = null !== $origin && $origin !== $form ? $origin->getName() : '_form';
      $errors[$name][] = $error->getMessage();
    }

    return $errors;
  }
}
