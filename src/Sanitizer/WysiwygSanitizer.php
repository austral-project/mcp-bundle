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

use Austral\McpBundle\Exception\McpToolException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Austral Wysiwyg Sanitizer.
 *
 * Cleans the HTML sent by the AI for a wysiwyg field (WysiwygField of form-bundle) on the server: only the
 * elements of the editor are kept (the others are replaced by their content), with their attributes, and the
 * attribute "style" keeps only the CSS properties of the "tagStyles" of the field (tags and properties joined
 * by "|", as the editor reads them), added to DEFAULT_TAG_STYLES. The elements script and style are removed with
 * their content before (in a body, html-sanitizer would keep the text of a style) and the links always get
 * rel="noopener noreferrer". An HTML longer than MAX_INPUT_LENGTH is refused before any work.
 *
 * The removal of script and style reads the HTML once, in linear time (possessive quantifiers only): the
 * comments (ended by "-->" or "--!>", or empty: "<!-->", "<!--->", as the HTML tokenizer reads them) and the other
 * tags are skipped whole, so that a "<script>" in the value of an attribute or in a comment is not taken for a tag.
 * An HTML in which a removal makes a new script or style (nested parts of tags) is refused rather than read again,
 * as is an HTML that PCRE cannot read within its limits. The text of a "script data double escaped"
 * (<script><!--<script></script>alert(2)</script>) is not removed after the first "</script>": it is left as text,
 * escaped by html-sanitizer, harmless.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WysiwygSanitizer
{
  /**
   * Elements of the editor and their attributes ("style" is added from the tagStyles).
   */
  public const array ELEMENTS = [
    'p' => ['lang', 'title'],
    'div' => ['lang', 'title'],
    'span' => ['lang', 'title'],
    'br' => [],
    'hr' => [],
    'ul' => ['lang', 'title'],
    'ol' => ['lang', 'title'],
    'li' => ['lang', 'title'],
    'a' => ['href', 'title', 'target', 'lang'],
    'strong' => [],
    'b' => [],
    'em' => [],
    'i' => [],
    'u' => [],
    's' => [],
    'del' => [],
    'strike' => [],
    'sub' => [],
    'sup' => [],
  ];

  /**
   * CSS properties allowed without tagStyles: the alignment of the button "paragraph" of the toolbar.
   */
  public const array DEFAULT_TAG_STYLES = [
    'p|div|li' => 'text-align',
  ];

  /**
   * Schemes of the links.
   */
  public const array LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

  /**
   * Attribute "rel" forced on every link: a link opened in a new tab cannot reach the page of the admin.
   */
  public const string LINK_REL = 'noopener noreferrer';

  /**
   * Bytes of HTML accepted at most (64 KiB): far above the text of a field of the editor, it bounds the time and the
   * memory of the cleaning. The HTML parser of html-sanitizer (lexbor) and its DOM visitor take a time quadratic in
   * the depth of the tree: an HTML made only of unclosed elements ("<div><div>..." or "<b><b>...") is the worst case,
   * measured under 0.2 second at 64 KiB, but 1.2 seconds at 128 KiB and more than 30 seconds at 512 KiB. A longer
   * HTML is refused (McpToolException), never cut.
   */
  public const int MAX_INPUT_LENGTH = 65_536;

  /**
   * Inside of a tag after its name, to its ">" (excluded) or to the end of the HTML: the values of the attributes
   * after "=", quoted or not, are read whole, so that a ">" or a "<" in a quoted value does not end the tag.
   */
  private const string TAG_BODY = '[^>"\'=]*+(?:(?:=\s*+(?:"[^"]*+(?:"|\z)|\'[^\']*+(?:\'|\z))?|["\'])[^>"\'=]*+)*+';

  /**
   * Parts of the HTML read in one pass, in this order: a comment (empty "<!-->" or "<!--->", or ended by "-->",
   * "--!>" or the end of the HTML), a bogus comment ("<!", "<?", "</" without a name), an element script or style
   * (group 1: its name) from its opening tag to its closing tag or to the end of the HTML, any other tag. Only the
   * elements script and style are removed, the other parts are kept as they are.
   */
  private const string DROPPED_ELEMENTS = '~<!--(?:-?>|[^-]*+(?:-(?!-!?>)[^-]*+)*+(?:--!?>|\z))'
    .'|<(?:[!?]|/(?![a-z]))[^>]*+>?'
    .'|<(script|style)(?=[\s/>]|\z)'.self::TAG_BODY.'(?:>[^<]*+(?:<(?!/\1(?=[\s/>]|\z))[^<]*+)*+(?:</\1[^>]*+>?)?)?'
    .'|</?[a-z]'.self::TAG_BODY.'>?~is';

  /**
   * Sanitizers by tagStyles, built once.
   *
   * @var array<string, HtmlSanitizer>
   */
  private array $sanitizers = [];

  /**
   * sanitize
   *
   * @param string               $html
   * @param array<string, mixed> $tagStyles Tags => CSS properties, both joined by "|" (option wysiwyg_options.tagStyles)
   *
   * @return string
   *
   * @throws McpToolException when the HTML is longer than MAX_INPUT_LENGTH or cannot be read
   */
  public function sanitize(string $html, array $tagStyles = []): string
  {
    if (\strlen($html) > self::MAX_INPUT_LENGTH)
    {
      throw new McpToolException('mcp.errors.html_too_long', ['%max%' => (string) self::MAX_INPUT_LENGTH]);
    }
    $properties = self::properties($tagStyles);
    $key = hash('xxh128', serialize($properties));

    return ($this->sanitizers[$key] ??= self::create($properties))->sanitize(self::dropElements($html));
  }

  /**
   * dropElements
   * Removes the elements script and style with their content in one pass. A second pass must find none: a removal
   * that joins the parts of another script or style is refused, never read again (each pass is linear, a loop
   * would not be).
   *
   * @param string $html
   *
   * @return string
   *
   * @throws McpToolException when PCRE fails (limits) or when a removal makes a new script or style
   */
  private static function dropElements(string $html): string
  {
    $dropped = self::replace($html);
    if ($dropped !== $html && self::replace($dropped) !== $dropped)
    {
      throw new McpToolException('mcp.errors.html_invalid');
    }

    return $dropped;
  }

  /**
   * replace
   * One pass of DROPPED_ELEMENTS: the elements script and style are replaced by nothing, the other parts by
   * themselves.
   *
   * @param string $html
   *
   * @return string
   *
   * @throws McpToolException when PCRE fails (backtrack limit, JIT stack...): the HTML is never let through uncleaned
   */
  private static function replace(string $html): string
  {
    $replaced = preg_replace_callback(self::DROPPED_ELEMENTS, static fn (array $match): string => '' !== ($match[1] ?? '') ? '' : $match[0], $html);
    if (null === $replaced)
    {
      throw new McpToolException('mcp.errors.html_invalid');
    }

    return $replaced;
  }

  /**
   * properties
   * CSS properties allowed by element: DEFAULT_TAG_STYLES then $tagStyles, for the elements of the editor only.
   *
   * @param array<string, mixed> $tagStyles
   *
   * @return array<string, list<string>>
   */
  public static function properties(array $tagStyles): array
  {
    $properties = [];
    foreach ([self::DEFAULT_TAG_STYLES, $tagStyles] as $styles)
    {
      foreach ($styles as $tags => $names)
      {
        if (!\is_string($names))
        {
          continue;
        }
        $names = array_filter(array_map(static fn (string $name): string => strtolower(trim($name)), explode('|', $names)), static fn (string $name): bool => 1 === preg_match('/^-?[a-z][a-z-]*$/D', $name));
        foreach (explode('|', (string) $tags) as $tag)
        {
          $tag = strtolower(trim($tag));
          if (isset(self::ELEMENTS[$tag]))
          {
            $properties[$tag] = array_values(array_unique([...$properties[$tag] ?? [], ...$names]));
          }
        }
      }
    }
    ksort($properties);

    return $properties;
  }

  /**
   * create
   *
   * @param array<string, list<string>> $properties
   *
   * @return HtmlSanitizer
   */
  private static function create(array $properties): HtmlSanitizer
  {
    $config = new HtmlSanitizerConfig()
      ->defaultAction(HtmlSanitizerAction::Block)
      ->dropElement('script')
      ->dropElement('style')
      ->dropElement('iframe')
      ->dropElement('object')
      ->dropElement('embed')
      ->allowLinkSchemes(self::LINK_SCHEMES)
      ->allowRelativeLinks()
      ->forceAttribute('a', 'rel', self::LINK_REL)
      ->withMaxInputLength(self::MAX_INPUT_LENGTH);
    foreach (self::ELEMENTS as $element => $attributes)
    {
      $config = $config->allowElement($element, isset($properties[$element]) ? [...$attributes, 'style'] : $attributes);
    }
    if ([] !== $properties)
    {
      $config = $config->withAttributeSanitizer(new StyleAttributeSanitizer($properties));
    }

    return new HtmlSanitizer($config);
  }
}
