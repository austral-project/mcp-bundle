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

namespace Austral\McpBundle\Module;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Page\EntityQuery;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Page\ListConfigurator;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\FormBundle\Form\Type\AustralFormType;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Schema\ExposedField;
use Austral\McpBundle\Schema\FieldSchemaFactory;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Module Entities.
 *
 * The entities of an MCP module, read and saved as the admin does: through EntityQuery (the restrictions of the
 * Admin, of the listeners and of the variants apply), with the form of the admin module built and saved by
 * FormPage of admin-bundle (the events of the admin are dispatched). The form is submitted with the method PATCH
 * (the fields that are not sent keep their value) and without CSRF token (the MCP calls are authenticated by an
 * access token, never by a cookie). The extra actions, which get the module of the admin and the request instead of
 * a ModuleContext, use the variants findInModule(), formInModule() and saveInModule().
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ModuleEntities
{
  /**
   * Method of the form: a partial submission.
   */
  public const string FORM_METHOD = 'PATCH';

  /**
   * ModuleEntities constructor
   *
   * @param EntityQuery           $query
   * @param FormPage              $formPage
   * @param FormRegistryInterface $formRegistry
   * @param FieldSchemaFactory    $schemas
   */
  public function __construct(
    private readonly EntityQuery $query,
    private readonly FormPage $formPage,
    private readonly FormRegistryInterface $formRegistry,
    private readonly FieldSchemaFactory $schemas,
  ) {
  }

  /**
   * getQuery
   *
   * @return EntityQuery
   */
  public function getQuery(): EntityQuery
  {
    return $this->query;
  }

  /**
   * find
   *
   * @param ModuleContext $context
   * @param string        $id
   * @param string        $action  Action done on the entity, for the rights by object of the module (ObjectAccess)
   *
   * @return object
   *
   * @throws McpToolException when the entity does not exist, is outside the restrictions of the module or the action is
   *                          refused on it by the rights by object
   */
  public function find(ModuleContext $context, string $id, string $action = ModuleAction::LIST): object
  {
    return $this->findInModule($context->getModule(), $context->getRequest(), $id, $action);
  }

  /**
   * findInModule
   * find() for an extra action, which gets the module of the admin and the request (McpModuleActionInterface).
   *
   * @param Module  $module
   * @param Request $request
   * @param string  $id
   * @param string  $action  Action done on the entity, for the rights by object of the module (ObjectAccess)
   *
   * @return object
   *
   * @throws McpToolException when the entity does not exist, is outside the restrictions of the module or the action is
   *                          refused on it by the rights by object
   */
  public function findInModule(Module $module, Request $request, string $id, string $action = ModuleAction::LIST): object
  {
    try
    {
      $object = $this->query->find($module, $request, $id);
    }
    catch (NotFoundHttpException $exception)
    {
      throw new McpToolException('mcp.errors.not_found', ['%id%' => $id], [], $exception);
    }
    if (!$module->isGranted($action, $object))
    {
      throw new McpToolException('mcp.errors.not_found', ['%id%' => $id]);
    }

    return $object;
  }

  /**
   * identifier
   *
   * @param ModuleContext $context
   * @param object        $object
   *
   * @return string Value of the identifier of the entity
   */
  public function identifier(ModuleContext $context, object $object): string
  {
    $metadata = $context->getModule()->getEntityManager()->getClassMetadata();
    $value = $metadata?->getIdentifierValues($object)[$this->query->identifier($context->getModule())] ?? null;

    return \is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
  }

  /**
   * label
   *
   * @param object $object
   *
   * @return string Label of the entity, as in the admin
   */
  public function label(object $object): string
  {
    return ListConfigurator::label($object);
  }

  /**
   * form
   * Form of the admin module (FormPage::createForm()) for $object, or for a new entity (to read the fields).
   *
   * @param ModuleContext $context
   * @param object|null   $object
   *
   * @return FormInterface<mixed>
   */
  public function form(ModuleContext $context, ?object $object = null): FormInterface
  {
    return $this->formInModule($context->getModule(), $context->getRequest(), $object);
  }

  /**
   * formInModule
   * form() for an extra action, which gets the module of the admin and the request (McpModuleActionInterface). For
   * a translated entity, give the module of its language (EntityLanguage::applyToModule()).
   *
   * @param Module      $module
   * @param Request     $request
   * @param object|null $object
   *
   * @return FormInterface<mixed>
   */
  public function formInModule(Module $module, Request $request, ?object $object = null): FormInterface
  {
    $options = ['method' => self::FORM_METHOD];
    // "csrf_protection" exists only when the CSRF extension of the form component is enabled.
    if ($this->formRegistry->getType(AustralFormType::class)->getOptionsResolver()->isDefined('csrf_protection'))
    {
      $options['csrf_protection'] = false;
    }

    return $this->formPage->createForm($module, $request, $object ?? $this->formPage->newObject($module), false, $options);
  }

  /**
   * save
   * Saves the entity of a valid form built by form(), as the admin does (FormPage::save()).
   *
   * @param ModuleContext        $context
   * @param FormInterface<mixed> $form
   * @param object               $object
   *
   * @return void
   */
  public function save(ModuleContext $context, FormInterface $form, object $object): void
  {
    $this->saveInModule($context->getModule(), $context->getRequest(), $form, $object);
  }

  /**
   * saveInModule
   * save() for an extra action, which gets the module of the admin and the request (McpModuleActionInterface). For a
   * translated entity, give the module of its language (EntityLanguage::applyToModule()).
   *
   * @param Module               $module
   * @param Request              $request
   * @param FormInterface<mixed> $form    Built by formInModule()
   * @param object               $object
   *
   * @return void
   */
  public function saveInModule(Module $module, Request $request, FormInterface $form, object $object): void
  {
    $this->formPage->save($module, $request, $form, $object);
  }

  /**
   * fields
   *
   * @param ModuleContext        $context
   * @param FormInterface<mixed> $form    Built by form()
   *
   * @return array<string, ExposedField>
   */
  public function fields(ModuleContext $context, FormInterface $form): array
  {
    return $this->schemas->exposedFields($context->getDefinition(), $form);
  }

  /**
   * values
   *
   * @param array<string, ExposedField> $fields
   * @param FormInterface<mixed>        $form   Built by form()
   *
   * @return array<string, mixed> Values of the exposed fields, by name
   */
  public function values(array $fields, FormInterface $form): array
  {
    $values = [];
    foreach ($fields as $name => $field)
    {
      $values[$name] = $field->read($form->get($name));
    }

    return $values;
  }

  /**
   * output
   * An entity as the tools <module>_get and <module>_update return it; for a translated module, with the language
   * of the values and the languages of the existing translations of the entity.
   *
   * @param ModuleContext        $context
   * @param object               $object
   * @param array<string, mixed> $values  Values of the exposed fields, by name
   *
   * @return array{id: string, label: string, language?: string|null, languages?: list<string>, fields: array<string, mixed>|\stdClass}
   */
  public function output(ModuleContext $context, object $object, array $values): array
  {
    $output = [
      'id' => $this->identifier($context, $object),
      'label' => $this->label($object),
    ];
    if ($context->isTranslated() && $object instanceof TranslateMasterInterface)
    {
      $output['language'] = $context->getLanguage();
      $output['languages'] = EntityLanguage::languages($object);
    }
    // An empty PHP array is a JSON list: the fields are an object.
    $output['fields'] = [] !== $values ? $values : new \stdClass();

    return $output;
  }

  /**
   * properties
   *
   * @param array<string, ExposedField> $fields
   *
   * @return array<string, array<string, mixed>> JSON Schema of the fields, by name
   */
  public static function properties(array $fields): array
  {
    return array_map(static fn (ExposedField $field): array => $field->getSchema(), $fields);
  }
}
