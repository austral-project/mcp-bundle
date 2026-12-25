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

use Austral\McpBundle\Sanitizer\WysiwygSanitizer;
use Symfony\Component\Form\FormInterface;

/**
 * Austral Exposed Field.
 *
 * A field of the form of an admin module that the AI can read and change: its kind (deduced from its Symfony form
 * type), its JSON Schema, and the conversions between the values of the form and the JSON values. Built by
 * FieldSchemaFactory, for one form.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ExposedField
{
  /**
   * A text (TextType, and the types built on it: TextareaType, EmailType...): the simple search of the list looks in it.
   */
  public const string KIND_STRING = 'string';

  /**
   * The HTML of a wysiwyg field, cleaned on the server.
   */
  public const string KIND_HTML = 'html';

  /**
   * A checkbox or a switch.
   */
  public const string KIND_BOOLEAN = 'boolean';

  /**
   * An integer (IntegerType).
   */
  public const string KIND_INTEGER = 'integer';

  /**
   * A number (NumberType).
   */
  public const string KIND_NUMBER = 'number';

  /**
   * A date, a time or both, as a string in the format of the form.
   */
  public const string KIND_DATE = 'date';

  /**
   * One or several values of a choice field.
   */
  public const string KIND_CHOICE = 'choice';

  /**
   * One or several ids of the entities of an entity field.
   */
  public const string KIND_ENTITY = 'entity';

  /**
   * ExposedField constructor
   *
   * @param string               $name
   * @param string               $kind      One of the KIND_ constants
   * @param array<string, mixed> $schema    JSON Schema of the value
   * @param bool                 $multiple  Choice or entity field with several values
   * @param array<string, mixed> $tagStyles Tags => CSS properties of a wysiwyg field
   */
  public function __construct(
    private readonly string $name,
    private readonly string $kind,
    private readonly array $schema,
    private readonly bool $multiple = false,
    private readonly array $tagStyles = [],
  ) {
  }

  /**
   * getName
   *
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * getSchema
   *
   * @return array<string, mixed>
   */
  public function getSchema(): array
  {
    return $this->schema;
  }

  /**
   * isSearchable
   * A text, of one or several lines, not the HTML of a wysiwyg field: the simple search of the list looks in it.
   *
   * @return bool
   */
  public function isSearchable(): bool
  {
    return self::KIND_STRING === $this->kind;
  }

  /**
   * read
   * Value of the field for the AI: the model value for the texts, numbers and booleans, the value of the form
   * (same format as the one to send) for the dates, choices and entities.
   *
   * @param FormInterface<mixed> $form Child of the form for this field
   *
   * @return mixed
   */
  public function read(FormInterface $form): mixed
  {
    return match ($this->kind)
    {
      self::KIND_BOOLEAN => (bool) $form->getData(),
      self::KIND_INTEGER, self::KIND_NUMBER => is_numeric($data = $form->getData()) ? $data : null,
      self::KIND_STRING, self::KIND_HTML => \is_scalar($data = $form->getData()) || $data instanceof \Stringable ? (string) $data : null,
      default => $this->scalarOrList($form->getViewData(), $this->multiple),
    };
  }

  /**
   * toSubmitted
   * Value sent by the AI, checked against the schema, to the value submitted to the form. The HTML of a wysiwyg
   * field is cleaned here, before the form.
   *
   * @param mixed            $value
   * @param WysiwygSanitizer $sanitizer
   *
   * @return mixed
   */
  public function toSubmitted(mixed $value, WysiwygSanitizer $sanitizer): mixed
  {
    if (null === $value)
    {
      return $this->multiple ? [] : null;
    }

    return match ($this->kind)
    {
      self::KIND_BOOLEAN => true === $value ? '1' : null,
      self::KIND_HTML => \is_string($value) ? $sanitizer->sanitize($value, $this->tagStyles) : null,
      default => \is_array($value) ? $this->stringList($value) : (\is_scalar($value) ? (string) $value : null),
    };
  }

  /**
   * scalarOrList
   *
   * @param mixed $value
   * @param bool  $multiple
   *
   * @return string|list<string>|null
   */
  private function scalarOrList(mixed $value, bool $multiple): string|array|null
  {
    if ($multiple)
    {
      return \is_array($value) ? $this->stringList($value) : [];
    }

    return \is_scalar($value) && '' !== (string) $value ? (string) $value : null;
  }

  /**
   * stringList
   * The values of a multiple choice or entity field as strings (an item that is not a scalar is an empty string).
   *
   * @param array<array-key, mixed> $values
   *
   * @return list<string>
   */
  private function stringList(array $values): array
  {
    return array_values(array_map(static fn (mixed $item): string => \is_scalar($item) ? (string) $item : '', $values));
  }
}
