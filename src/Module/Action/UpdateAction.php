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
use Austral\FormBundle\Handler\FormHandler;
use Austral\FormBundle\Handler\FormResult;
use Austral\McpBundle\Exception\McpToolException;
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
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class UpdateAction
{
  /**
   * UpdateAction constructor
   *
   * @param ModuleEntities   $entities
   * @param FormHandler      $formHandler
   * @param WysiwygSanitizer $sanitizer
   * @param McpTranslator    $translator
   */
  public function __construct(
    private readonly ModuleEntities $entities,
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
    $definition = new Tool(
      $context->getToolName(McpModuleDefinition::ACTION_UPDATE),
      $this->translator->trans('mcp.tools.update.title', $parameters),
      [
        'type' => 'object',
        'properties' => [
          'id' => ['type' => 'string', 'description' => $this->translator->trans('mcp.tools.update.id', $parameters)],
          'fields' => [
            'type' => 'object',
            'description' => $this->translator->trans('mcp.tools.update.fields', $parameters),
            'properties' => $properties,
            'additionalProperties' => false,
            'minProperties' => 1,
          ],
        ],
        'required' => ['id', 'fields'],
        'additionalProperties' => false,
      ],
      trim($this->translator->trans('mcp.tools.update.description', $parameters).' '.$context->getDescription()),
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
   * @throws McpToolException when a field is not exposed or the form is not valid
   * @throws \LogicException  when the form was not submitted
   */
  private function execute(ModuleContext $context, array $arguments): array
  {
    $object = $this->entities->find($context, \is_string($arguments['id'] ?? null) ? $arguments['id'] : '');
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

    $result = $this->formHandler->process($form, self::submission($context->getRequest(), $form, $data), function (FormInterface $form) use ($context, $object): void {
      $this->entities->save($context, $form, $object);
    });
    if (FormResult::STATUS_INVALID === $result->getStatus())
    {
      // The form wrote the values into the entity: they are reloaded, a later flush of the request saves nothing.
      if ($object instanceof EntityInterface)
      {
        $context->getModule()->getEntityManager()->refresh($object);
      }
      throw new McpToolException('mcp.errors.invalid', [], ['errors' => self::errors($form)]);
    }
    if (!$result->isSaved())
    {
      throw new \LogicException(\sprintf('The form of the MCP module "%s" was not submitted.', $context->getDefinition()->getName()));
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
  private static function submission(Request $request, FormInterface $form, array $data): Request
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
  private static function errors(FormInterface $form): array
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
