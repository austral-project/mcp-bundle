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

namespace Austral\McpBundle\Sanitizer;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Austral Style Attribute Sanitizer.
 *
 * Keeps, in the attribute "style", only the CSS properties allowed for the element (the "tagStyles" of a wysiwyg
 * field) and drops the values that can load or run something (url(), expression(), javascript:...). The attribute
 * is removed when nothing is left.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class StyleAttributeSanitizer implements AttributeSanitizerInterface
{
  /**
   * Values never kept, whatever the property.
   */
  private const string FORBIDDEN_VALUE = '/(url\s*\(|expression\s*\(|javascript:|vbscript:|data:|@import|\\\\|<|>)/i';

  /**
   * StyleAttributeSanitizer constructor
   *
   * @param array<string, list<string>> $properties CSS properties allowed by element
   */
  public function __construct(private readonly array $properties)
  {
  }

  /**
   * {@inheritDoc}
   *
   * @return list<string>
   */
  public function getSupportedElements(): array
  {
    return array_keys($this->properties);
  }

  /**
   * {@inheritDoc}
   *
   * @return list<string>
   */
  public function getSupportedAttributes(): array
  {
    return ['style'];
  }

  /**
   * {@inheritDoc}
   */
  public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
  {
    $allowed = $this->properties[$element] ?? [];
    $declarations = [];
    foreach (explode(';', $value) as $declaration)
    {
      $parts = explode(':', $declaration, 2);
      if (2 !== \count($parts))
      {
        continue;
      }
      $property = strtolower(trim($parts[0]));
      $propertyValue = trim($parts[1]);
      if ('' === $propertyValue || !\in_array($property, $allowed, true) || 1 === preg_match(self::FORBIDDEN_VALUE, $propertyValue))
      {
        continue;
      }
      $declarations[] = "{$property}: {$propertyValue}";
    }

    return [] !== $declarations ? implode('; ', $declarations).';' : null;
  }
}
