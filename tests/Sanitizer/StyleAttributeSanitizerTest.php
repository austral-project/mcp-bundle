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

namespace Austral\McpBundle\Tests\Sanitizer;

use Austral\McpBundle\Sanitizer\StyleAttributeSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Austral Style Attribute Sanitizer Test.
 *
 * The attribute "style" keeps only the CSS properties allowed for its element, without the values that can load or
 * run something.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class StyleAttributeSanitizerTest extends TestCase
{
  public function testTheSupportedElementsAndAttributes(): void
  {
    $sanitizer = new StyleAttributeSanitizer(['p' => ['color'], 'span' => ['color']]);

    self::assertSame(['p', 'span'], $sanitizer->getSupportedElements());
    self::assertSame(['style'], $sanitizer->getSupportedAttributes());
  }

  public function testOnlyTheAllowedPropertiesAreKept(): void
  {
    self::assertSame('color: red; text-align: left;', self::sanitize('p', 'COLOR: red; position: fixed; text-align: left; z-index: 99'));
  }

  public function testTheAttributeIsRemovedWhenNothingIsLeft(): void
  {
    self::assertNull(self::sanitize('p', 'position: fixed'));
    self::assertNull(self::sanitize('div', 'color: red'));
  }

  public function testTheMalformedDeclarationsAreIgnored(): void
  {
    self::assertSame('color: blue;', self::sanitize('p', 'color; color:; color: blue;;'));
  }

  /**
   * forbiddenValues
   *
   * @return iterable<string, array{string}>
   */
  public static function forbiddenValues(): iterable
  {
    yield 'url()' => ['color: url(https://evil.example/x.png)'];
    yield 'url ( with spaces' => ['color: URL (x.png)'];
    yield 'expression()' => ['color: expression(alert(1))'];
    yield 'javascript:' => ['color: javascript:alert(1)'];
    yield 'vbscript:' => ['color: vbscript:msgbox(1)'];
    yield 'data:' => ['color: data:text/html;base64,AAAA'];
    yield '@import' => ['color: red @import "x.css"'];
    yield 'escape' => ['color: \75 rl(x)'];
    yield 'tag' => ['color: red</style><script>'];
  }

  #[DataProvider('forbiddenValues')]
  public function testTheDangerousValuesAreRemoved(string $style): void
  {
    self::assertNull(self::sanitize('p', $style));
  }

  /**
   * sanitize
   *
   * @param string $element
   * @param string $style
   *
   * @return string|null
   */
  private static function sanitize(string $element, string $style): ?string
  {
    return new StyleAttributeSanitizer(['p' => ['color', 'text-align']])->sanitizeAttribute($element, 'style', $style, new HtmlSanitizerConfig());
  }
}
