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

namespace Austral\McpBundle\Schema;

use Austral\FormBundle\Field\Field;
use Austral\FormBundle\Field\WysiwygField;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Translation\McpTranslator;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\ChoiceList\ChoiceListInterface;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Field Schema Factory.
 *
 * The fields of the form of an admin module exposed to the AI: the visible fields of the form (those the user can
 * change in the admin), less the fields excluded by the MCP module and the fields whose type cannot be sent as
 * JSON (files, collections, passwords...). The type of the JSON Schema comes from the Symfony form type, the
 * description from the label and the help of the field (translated), its option "mcp_description" (form-bundle)
 * and "fields.descriptions" of the MCP module.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FieldSchemaFactory
{
  /**
   * Option of a field (form-bundle) giving more to the AI than its help.
   */
  public const string OPTION_DESCRIPTION = 'mcp_description';

  /**
   * Choices listed in the description of a field; above, only the values are given.
   */
  private const int CHOICES_IN_DESCRIPTION = 50;

  /**
   * FieldSchemaFactory constructor
   *
   * @param McpTranslator $translator
   */
  public function __construct(private readonly McpTranslator $translator)
  {
  }

  /**
   * exposedFields
   *
   * @param McpModuleDefinition  $definition
   * @param FormInterface<mixed> $form       Form of the admin module (FormPage::createForm())
   *
   * @return array<string, ExposedField> By name, in the order of the mapper
   *
   * @throws \LogicException when the form is not an Austral form (no mapper)
   */
  public function exposedFields(McpModuleDefinition $definition, FormInterface $form): array
  {
    $mapper = $form->getConfig()->getOption('mapper');
    if (!$mapper instanceof FormMapper)
    {
      throw new \LogicException(\sprintf('The form "%s" is not an Austral form (option "mapper").', $form->getName()));
    }
    $fields = [];
    foreach ($mapper->getFields() as $name => $field)
    {
      $name = (string) $name;
      if ($definition->isExcluded($name) || $field->isDisplayOnly() || !$form->has($name))
      {
        continue;
      }
      $exposed = $this->exposedField($definition, $field, $form->get($name));
      if (null !== $exposed)
      {
        $fields[$name] = $exposed;
      }
    }

    return $fields;
  }

  /**
   * exposedField
   *
   * @param McpModuleDefinition  $definition
   * @param Field                $field
   * @param FormInterface<mixed> $form       Child of the form for this field
   *
   * @return ExposedField|null Null when the type of the field cannot be sent as JSON
   */
  private function exposedField(McpModuleDefinition $definition, Field $field, FormInterface $form): ?ExposedField
  {
    $types = self::types($form);
    $kind = self::kind($field, $form, $types);
    if (null === $kind)
    {
      return null;
    }
    $config = $form->getConfig();
    $multiple = \in_array($kind, [ExposedField::KIND_CHOICE, ExposedField::KIND_ENTITY], true) && $config->hasOption('multiple') && (bool) $config->getOption('multiple');
    [$schema, $notes] = $this->schema($kind, $form, $types);

    if ($multiple)
    {
      $schema = ['type' => 'array', 'items' => $schema];
    }
    elseif (!$field->isRequired())
    {
      $schema['type'] = [$schema['type'], 'null'];
      if (isset($schema['enum']) && \is_array($schema['enum']))
      {
        $schema['enum'][] = null;
      }
    }
    if ($field->isRequired())
    {
      $notes[] = $this->translator->trans('mcp.fields.required');
    }

    $label = $field->getLabel();
    if (\is_string($label) && '' !== $label)
    {
      $schema['title'] = $this->translator->trans($label);
    }
    $description = implode(' ', array_filter([...$this->descriptions($definition, $field), ...$notes], static fn (string $text): bool => '' !== $text));
    if ('' !== $description)
    {
      $schema['description'] = $description;
    }

    return new ExposedField($field->getName(), $kind, $schema, $multiple, ExposedField::KIND_HTML === $kind ? self::tagStyles($field) : []);
  }

  /**
   * kind
   * Kind of the value of a field, from its Symfony form type.
   *
   * @param Field                $field
   * @param FormInterface<mixed> $form  Child of the form for this field
   * @param array<string, true>  $types Classes of its form type and of their parents
   *
   * @return string|null One of the KIND_ constants of ExposedField, null when the field cannot be sent as JSON
   */
  private static function kind(Field $field, FormInterface $form, array $types): ?string
  {
    return match (true)
    {
      isset($types[PasswordType::class]), !isset($types[ChoiceType::class]) && $form->getConfig()->getCompound() => null,
      isset($types[CheckboxType::class]) => ExposedField::KIND_BOOLEAN,
      isset($types[IntegerType::class]) => ExposedField::KIND_INTEGER,
      isset($types[NumberType::class]) => ExposedField::KIND_NUMBER,
      isset($types[DateType::class]), isset($types[TimeType::class]), isset($types[DateTimeType::class]) => ExposedField::KIND_DATE,
      isset($types[EntityType::class]) => ExposedField::KIND_ENTITY,
      isset($types[ChoiceType::class]) => ExposedField::KIND_CHOICE,
      isset($types[TextareaType::class]) && $field instanceof WysiwygField => ExposedField::KIND_HTML,
      isset($types[TextType::class]) => ExposedField::KIND_STRING,
      default => null,
    };
  }

  /**
   * schema
   * JSON Schema of one value of a field, and the notes on its format given to the AI.
   *
   * @param string               $kind  One of the KIND_ constants of ExposedField
   * @param FormInterface<mixed> $form  Child of the form for this field
   * @param array<string, true>  $types Classes of its form type and of their parents
   *
   * @return array{0: array<string, mixed>, 1: list<string>}
   */
  private function schema(string $kind, FormInterface $form, array $types): array
  {
    $config = $form->getConfig();
    $notes = [];
    switch ($kind)
    {
      case ExposedField::KIND_BOOLEAN:
      case ExposedField::KIND_INTEGER:
      case ExposedField::KIND_NUMBER:
        return [['type' => $kind], []];

      case ExposedField::KIND_DATE:
        return [['type' => 'string'], [$this->translator->trans('mcp.fields.format', ['%format%' => self::dateFormat($form, $types)])]];

      case ExposedField::KIND_ENTITY:
        $class = $config->getOption('class');

        return [['type' => 'string'], [$this->translator->trans('mcp.fields.entity', ['%entity%' => \is_string($class) ? substr((string) strrchr('\\'.$class, '\\'), 1) : ''])]];

      case ExposedField::KIND_CHOICE:
        $schema = ['type' => 'string'];
        $choiceList = $config->getAttribute('choice_list');
        if ($choiceList instanceof ChoiceListInterface)
        {
          $values = array_values(array_map('strval', $choiceList->getValues()));
          $schema['enum'] = $values;
          if (\count($values) <= self::CHOICES_IN_DESCRIPTION)
          {
            $notes[] = $this->translator->trans('mcp.fields.choices', ['%choices%' => $this->choices($choiceList, $form)]);
          }
        }

        return [$schema, $notes];

      case ExposedField::KIND_HTML:
        return [['type' => 'string', 'contentMediaType' => 'text/html'], [$this->translator->trans('mcp.fields.html')]];

      default:
        return [['type' => 'string'], []];
    }
  }

  /**
   * tagStyles
   *
   * @param Field $field Wysiwyg field
   *
   * @return array<string, mixed> Tags => CSS properties (option wysiwyg_options.tagStyles)
   */
  private static function tagStyles(Field $field): array
  {
    $options = $field->getOption('wysiwyg_options');

    return \is_array($options) && \is_array($options['tagStyles'] ?? null) ? $options['tagStyles'] : [];
  }

  /**
   * descriptions
   * Help of the field, its option "mcp_description" and "fields.descriptions" of the MCP module, translated.
   *
   * @param McpModuleDefinition $definition
   * @param Field               $field
   *
   * @return list<string>
   */
  private function descriptions(McpModuleDefinition $definition, Field $field): array
  {
    $descriptions = [];
    foreach ([$field->getOption('helper'), $field->getOption(self::OPTION_DESCRIPTION), $definition->getFieldDescription($field->getName())] as $text)
    {
      if (\is_string($text) && '' !== $text)
      {
        $descriptions[] = self::sentence(strip_tags($this->translator->trans($text)));
      }
    }

    return $descriptions;
  }

  /**
   * choices
   * "value (label), ..." for the description of a choice field.
   *
   * @param ChoiceListInterface  $choiceList
   * @param FormInterface<mixed> $form
   *
   * @return string
   */
  private function choices(ChoiceListInterface $choiceList, FormInterface $form): string
  {
    // false: the labels are not translated; null or true: the domain of the admin
    $domain = $form->getConfig()->getOption('choice_translation_domain');
    $domain = false === $domain || \is_string($domain) ? $domain : McpTranslator::DOMAIN;
    $choices = [];
    foreach ($choiceList->getOriginalKeys() as $value => $label)
    {
      $label = false === $domain ? (string) $label : $this->translator->trans((string) $label, [], $domain);
      $choices[] = (string) $value === $label ? (string) $value : "{$value} ({$label})";
    }

    return implode(', ', $choices);
  }

  /**
   * dateFormat
   *
   * @param FormInterface<mixed> $form
   * @param array<string, true>  $types
   *
   * @return string
   */
  private static function dateFormat(FormInterface $form, array $types): string
  {
    $config = $form->getConfig();
    if (isset($types[TimeType::class]))
    {
      return $config->getOption('with_seconds') ? 'HH:mm:ss' : 'HH:mm';
    }
    $format = $config->getOption('format');
    if (\is_string($format))
    {
      return $format;
    }

    return isset($types[DateTimeType::class]) ? "yyyy-MM-dd'T'HH:mm:ss" : 'yyyy-MM-dd';
  }

  /**
   * types
   * Classes of the form type of $form and of its parents.
   *
   * @param FormInterface<mixed> $form
   *
   * @return array<string, true>
   */
  private static function types(FormInterface $form): array
  {
    $types = [];
    for ($type = $form->getConfig()->getType(); null !== $type; $type = $type->getParent())
    {
      $types[$type->getInnerType()::class] = true;
    }

    return $types;
  }

  /**
   * sentence
   *
   * @param string $text
   *
   * @return string
   */
  private static function sentence(string $text): string
  {
    $text = trim($text);

    return '' === $text || \in_array(substr($text, -1), ['.', '!', '?'], true) ? $text : "{$text}.";
  }
}
