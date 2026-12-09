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

use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Sanitizer\WysiwygSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Austral Wysiwyg Sanitizer Test.
 *
 * The HTML sent by the AI for a wysiwyg field keeps only the elements of the editor, without scripts, events or
 * dangerous links, and the styles allowed by the tagStyles of the field. An HTML longer than 64 KiB, an HTML in which
 * a removal makes a new script or style and an HTML that PCRE cannot read are refused, in linear time.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WysiwygSanitizerTest extends TestCase
{
  public function testTheElementsOfTheEditorAreKept(): void
  {
    $html = '<p>A <strong>bold</strong>, <em>italic</em>, <u>underlined</u> text<br />with <a href="https://austral.dev" title="Austral">a link</a></p><ul><li>One</li></ul><ol><li>Two</li></ol>';

    // The links always get rel="noopener noreferrer"
    self::assertSame(str_replace('title="Austral">', 'title="Austral" rel="noopener noreferrer">', $html), new WysiwygSanitizer()->sanitize($html));
  }

  public function testTheScriptsAreRemovedWithTheirContent(): void
  {
    self::assertSame('<p>Hello </p>', new WysiwygSanitizer()->sanitize('<p>Hello <script>alert(1)</script></p>'));
  }

  /**
   * droppedElements
   *
   * @return iterable<string, array{string}>
   */
  public static function droppedElements(): iterable
  {
    yield 'iframe' => ['<iframe src="https://evil.example"></iframe>'];
    yield 'object' => ['<object data="x.swf"></object>'];
    yield 'embed' => ['<embed src="x.swf">'];
  }

  #[DataProvider('droppedElements')]
  public function testTheDangerousElementsAreDropped(string $element): void
  {
    self::assertSame('<p>Text</p>', new WysiwygSanitizer()->sanitize("<p>Text</p>{$element}"));
  }

  public function testTheStyleElementsAreDroppedWithTheirContent(): void
  {
    // dropElement('style') is ignored by symfony/html-sanitizer in the context "body" (style is an element of <head>)
    self::assertSame('<p>Text</p>', new WysiwygSanitizer()->sanitize('<p>Text</p><style>p { color: red }</style>'));
  }

  public function testTheOtherElementsAreReplacedByTheirContent(): void
  {
    self::assertSame('<p>Hi</p>Title', new WysiwygSanitizer()->sanitize('<p>Hi<img src="x.png"></p><h2>Title</h2>'));
  }

  public function testTheEventsAreRemoved(): void
  {
    self::assertSame('<p>Click</p>', new WysiwygSanitizer()->sanitize('<p onclick="steal()" onmouseover="steal()">Click</p>'));
  }

  public function testTheJavascriptLinksAreRemoved(): void
  {
    self::assertSame('<a rel="noopener noreferrer">Link</a>', new WysiwygSanitizer()->sanitize('<a href="javascript:alert(1)">Link</a>'));
  }

  public function testTheRelativeAndMailLinksAreKept(): void
  {
    $html = '<a href="/contact">Contact</a><a href="mailto:hello@austral.dev">Mail</a><a href="tel:+33100000000">Phone</a>';

    // "@" and "+" are encoded in the attributes
    self::assertSame('<a href="/contact" rel="noopener noreferrer">Contact</a><a href="mailto:hello&#64;austral.dev" rel="noopener noreferrer">Mail</a><a href="tel:&#43;33100000000" rel="noopener noreferrer">Phone</a>', new WysiwygSanitizer()->sanitize($html));
  }

  public function testTheRelOfALinkIsForced(): void
  {
    $html = '<a href="https://austral.dev" target="_blank" rel="opener">Austral</a>';

    self::assertSame('<a href="https://austral.dev" target="_blank" rel="noopener noreferrer">Austral</a>', new WysiwygSanitizer()->sanitize($html));
  }

  /**
   * scriptsAndStyles
   * Elements script and style written in any way: their content never reaches the HTML saved.
   *
   * @return iterable<string, array{string}>
   */
  public static function scriptsAndStyles(): iterable
  {
    yield 'uppercase style' => ['<STYLE>p { color: red }</STYLE>'];
    yield 'style with attributes' => ['<Style type="text/css" media="all">p { color: red }</sTyle>'];
    yield 'script with attributes' => ['<Script type="text/javascript" src="https://evil.example/x.js">alert(1)</Script>'];
    yield 'closing tag with spaces' => ['<script>alert(1)</script  >'];
    yield 'closing tag on another line' => ["<script>\nalert(1)\n</script\n>"];
    yield 'script not closed' => ['<script>alert(1)'];
    yield 'style not closed' => ['<style type="text/css">p { color: red }'];
    yield 'script in a style' => ['<style><script>alert(1)</script>p { color: red }</style>'];
    yield 'closing tag with attributes' => ['<script>alert(1)</script foo>'];
    yield 'script not closed with a quote not closed' => ['<script title="x>alert(1)'];
    yield 'script not closed with a tag not closed after' => ['<script>alert(1)<p title="x>y'];
  }

  #[DataProvider('scriptsAndStyles')]
  public function testTheScriptsAndStylesAreRemovedWithTheirContent(string $element): void
  {
    $html = new WysiwygSanitizer()->sanitize("<p>Text</p>{$element}");

    self::assertSame('<p>Text</p>', $html);
  }

  public function testTheTextAfterAClosedScriptIsKept(): void
  {
    self::assertSame('<p>Before</p><p>After</p>', new WysiwygSanitizer()->sanitize('<p>Before</p><SCRIPT type="module">alert(1)</SCRIPT><p>After</p>'));
  }

  /**
   * partsOfTagsAroundAScript
   * A script or a style written inside the parts of another tag: the outer tag is read whole (its name ends at
   * the "<"), so nothing is removed and html-sanitizer escapes what is left as text, without any element.
   *
   * @return iterable<string, array{string, string}>
   */
  public static function partsOfTagsAroundAScript(): iterable
  {
    yield 'script in the name of a script' => ['<scr<script>x</script>ipt>alert(1)</script>', 'xipt&gt;alert(1)'];
    yield 'style in the name of a style' => ['<sty<style>x</style>le>p { color: red }</style>', 'xle&gt;p { color: red }'];
  }

  #[DataProvider('partsOfTagsAroundAScript')]
  public function testAScriptInThePartsOfATagIsLeftAsHarmlessText(string $element, string $expected): void
  {
    $html = new WysiwygSanitizer()->sanitize("<p>Text</p>{$element}");

    self::assertSame("<p>Text</p>{$expected}", $html);
    self::assertStringNotContainsStringIgnoringCase('<script', $html);
    self::assertStringNotContainsStringIgnoringCase('<style', $html);
  }

  /**
   * keptContents
   * A "<script>" or a "<style>" that is not a tag (value of an attribute, comment) or a tag whose name only starts
   * with "script": nothing after it is removed.
   *
   * @return iterable<string, array{string, string}>
   */
  public static function keptContents(): iterable
  {
    yield 'script in a value between double quotes' => ['<p title="<script>">keep</p><p>keep2</p>', '<p title="&lt;script&gt;">keep</p><p>keep2</p>'];
    yield 'script in a value between single quotes' => ["<p title='<script>'>keep</p><p>keep2</p>", '<p title="&lt;script&gt;">keep</p><p>keep2</p>'];
    yield 'double quote in a value between single quotes' => ["<p title='a\"<script>'>keep</p><p>keep2</p>", '<p title="a&#34;&lt;script&gt;">keep</p><p>keep2</p>'];
    yield 'style in a value' => ['<p title="<style>">keep</p><p>keep2</p>', '<p title="&lt;style&gt;">keep</p><p>keep2</p>'];
    yield 'script in a comment' => ['<!-- <script>alert(1)</script> --><p>keep</p><p>keep2</p>', '<p>keep</p><p>keep2</p>'];
    yield 'opening script in a comment' => ['<!-- <script> --><p>keep</p><p>keep2</p>', '<p>keep</p><p>keep2</p>'];
    yield 'element scriptx' => ['<scriptx>keep</scriptx><p>keep2</p>', 'keep<p>keep2</p>'];
    yield 'element stylex' => ['<stylex>keep</stylex><p>keep2</p>', 'keep<p>keep2</p>'];
  }

  #[DataProvider('keptContents')]
  public function testTheContentAfterAScriptThatIsNotATagIsKept(string $html, string $expected): void
  {
    self::assertSame("<p>Text</p>{$expected}", new WysiwygSanitizer()->sanitize("<p>Text</p>{$html}"));
  }

  /**
   * rebuiltScripts
   * HTML in which the removal of a script or a style makes a new one: refused, never read again.
   *
   * @return iterable<string, array{string}>
   */
  public static function rebuiltScripts(): iterable
  {
    yield 'script around a script' => ['<<script></script>script>alert(1)</script>'];
    yield 'style around a style' => ['<<style></style>style>p { color: red }</style>'];
    yield 'script around a style' => ['<<style></style>script>alert(1)</script>'];
  }

  #[DataProvider('rebuiltScripts')]
  public function testAScriptRebuiltByARemovalIsRefused(string $html): void
  {
    try
    {
      new WysiwygSanitizer()->sanitize("<p>Text</p>{$html}");
      self::fail('A script rebuilt by a removal was accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.html_invalid', $exception->getMessageKey());
      self::assertSame([], $exception->getParameters());
    }
  }

  public function testAnErrorOfPcreIsRefused(): void
  {
    // Without JIT, the backtrack limit applies: the HTML is refused, never let through uncleaned
    $jit = (string) ini_get('pcre.jit');
    $backtrackLimit = (string) ini_get('pcre.backtrack_limit');

    try
    {
      ini_set('pcre.jit', '0');
      ini_set('pcre.backtrack_limit', '1');
      new WysiwygSanitizer()->sanitize('<p title="a">Text</p><script>alert(1)</script>');
      self::fail('An HTML that PCRE cannot read was accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.html_invalid', $exception->getMessageKey());
    }
    finally
    {
      ini_set('pcre.backtrack_limit', $backtrackLimit);
      ini_set('pcre.jit', $jit);
    }
    self::assertSame($backtrackLimit, ini_get('pcre.backtrack_limit'));
    self::assertSame($jit, ini_get('pcre.jit'));
  }

  /**
   * slowHtml
   * HTML that would take a quadratic time with a regular expression that reads again from each "<".
   *
   * @return iterable<string, array{string}>
   */
  public static function slowHtml(): iterable
  {
    yield 'opening scripts never closed' => [str_repeat('<script ', 8192)];
    yield 'script in the values of attributes' => [str_repeat('<p title="<script>">x</p>', 2600)];
    yield 'unclosed div elements' => [str_repeat('<div>', 13107)];
    yield 'unclosed b elements' => [str_repeat('<b>', 21845)];
  }

  #[DataProvider('slowHtml')]
  public function testTheHtmlIsReadInLinearTime(string $html): void
  {
    self::assertLessThanOrEqual(WysiwygSanitizer::MAX_INPUT_LENGTH, \strlen($html));
    $start = hrtime(true);
    $result = new WysiwygSanitizer()->sanitize($html);
    $seconds = (hrtime(true) - $start) / 1e9;

    self::assertLessThan(1.0, $seconds, "The HTML was cleaned in {$seconds} s.");
    self::assertStringNotContainsStringIgnoringCase('<script', $result);
  }

  public function testAnHtmlLongerThan64KibibytesIsRefused(): void
  {
    $text = str_repeat('a', WysiwygSanitizer::MAX_INPUT_LENGTH - 6);

    self::assertSame(65_536, WysiwygSanitizer::MAX_INPUT_LENGTH);

    try
    {
      new WysiwygSanitizer()->sanitize("<p>{$text}</p>");
      self::fail('An HTML longer than 64 KiB was accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.html_too_long', $exception->getMessageKey());
      self::assertSame(['%max%' => '65536'], $exception->getParameters());
    }
  }

  public function testAnHtmlOf64KibibytesIsKept(): void
  {
    $text = str_repeat('a', WysiwygSanitizer::MAX_INPUT_LENGTH - 7);

    self::assertSame("<p>{$text}</p>", new WysiwygSanitizer()->sanitize("<p>{$text}</p>"));
  }

  /**
   * shortComments
   * Comments that the HTML tokenizer ends early ("<!-->", "<!--->") or by "--!>", followed by a script or a style.
   *
   * @return iterable<string, array{string}>
   */
  public static function shortComments(): iterable
  {
    foreach (['empty comment' => '<!-->', 'empty comment with a dash' => '<!--->', 'comment ended by --!>' => '<!-- x --!>'] as $name => $comment)
    {
      yield "{$name} then a script" => ["{$comment}<script>alert(1)</script><p>keep</p>"];
      yield "{$name} then a style" => ["{$comment}<style>x</style><p>keep</p>"];
    }
  }

  #[DataProvider('shortComments')]
  public function testAScriptOrAStyleAfterAShortCommentIsRemoved(string $html): void
  {
    $result = new WysiwygSanitizer()->sanitize($html);

    self::assertStringNotContainsStringIgnoringCase('<script', $result);
    self::assertStringNotContainsString('alert', $result);
    self::assertStringNotContainsStringIgnoringCase('<style', $result);
    self::assertStringNotContainsString('x', $result);
    self::assertSame('<p>keep</p>', $result);
  }

  public function testTheStylesNeedTagStyles(): void
  {
    self::assertSame('<p>Red</p>', new WysiwygSanitizer()->sanitize('<p style="color: red">Red</p>'));
  }

  public function testTheStylesAreFilteredByTheTagStyles(): void
  {
    $html = '<p style="color: red; position: fixed; background: url(x.png)">Red</p><span style="color: red">Span</span>';

    self::assertSame('<p style="color: red;">Red</p><span>Span</span>', new WysiwygSanitizer()->sanitize($html, ['p' => 'color']));
  }

  public function testTheAlignmentIsAllowedByDefault(): void
  {
    self::assertSame('<p style="text-align: center;">Centered</p>', new WysiwygSanitizer()->sanitize('<p style="text-align: center; color: red">Centered</p>'));
  }

  public function testTheSanitizersAreBuiltOnceByTagStyles(): void
  {
    $sanitizer = new WysiwygSanitizer();
    $first = $sanitizer->sanitize('<p style="color: red">A</p>', ['p' => 'color']);
    $second = $sanitizer->sanitize('<p style="color: red">A</p>', []);

    self::assertSame('<p style="color: red;">A</p>', $first);
    self::assertSame('<p>A</p>', $second);
  }

  public function testThePropertiesOfTheTagStyles(): void
  {
    self::assertSame([
      'div' => ['text-align'],
      'li' => ['text-align'],
      'p' => ['text-align', 'color', 'font-size'],
      'span' => ['color', 'font-size'],
    ], WysiwygSanitizer::properties([
      'p|span' => 'color| Font-Size |url(x)',
      'img' => 'width',
      'div' => ['not a string'],
    ]));
  }
}
