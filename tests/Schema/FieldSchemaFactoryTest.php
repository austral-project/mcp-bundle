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

namespace Austral\McpBundle\Tests\Schema;

use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Page\FormPage;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Sanitizer\WysiwygSanitizer;
use Austral\McpBundle\Schema\ExposedField;
use Austral\McpBundle\Schema\FieldSchemaFactory;
use Austral\McpBundle\Tests\Fixtures\Entity\News;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Field Schema Factory Test.
 *
 * The fields of the form of the module "news" (NewsAdmin) exposed to the AI: their JSON Schema is deduced from their
 * form type, their description from their help, their option "mcp_description" and "fields.descriptions"; the
 * excluded fields and the fields that cannot be sent as JSON (password) are left out.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FieldSchemaFactoryTest extends McpTestCase
{
  public function testTheFieldsOfTheFormLessTheExcludedOnesAreExposed(): void
  {
    $fields = $this->fields(new McpModuleDefinition('news', 'news', exclude: ['secret']));

    self::assertSame(['title', 'subtitle', 'content', 'published', 'category', 'views', 'publishedAt'], array_keys($fields));
  }

  public function testWithoutExclusionEveryFieldThatCanBeSentIsExposed(): void
  {
    $fields = $this->fields(new McpModuleDefinition('news', 'news'));

    self::assertArrayHasKey('secret', $fields);
    // A password is never exposed
    self::assertArrayNotHasKey('accessCode', $fields);
  }

  public function testARequiredText(): void
  {
    $field = $this->fields(new McpModuleDefinition('news', 'news', descriptions: ['title' => '50 characters max']))['title'];

    self::assertTrue($field->isSearchable());
    self::assertSame([
      'type' => 'string',
      'title' => 'fields.title.entitled',
      'description' => 'Title of the news. 50 characters max. Required.',
    ], $field->getSchema());
  }

  public function testTheOptionMcpDescription(): void
  {
    $field = $this->fields(new McpModuleDefinition('news', 'news'))['subtitle'];

    self::assertSame(['string', 'null'], $field->getSchema()['type']);
    self::assertSame('Shown under the title.', $field->getSchema()['description']);
  }

  public function testAWysiwygField(): void
  {
    $field = $this->fields(new McpModuleDefinition('news', 'news'))['content'];

    self::assertFalse($field->isSearchable());
    self::assertSame(['string', 'null'], $field->getSchema()['type']);
    self::assertSame('text/html', $field->getSchema()['contentMediaType']);
    self::assertSame('HTML: paragraphs, lists, links and inline formatting; the other tags and styles are removed on the server.', $field->getSchema()['description']);
  }

  public function testASwitch(): void
  {
    $field = $this->fields(new McpModuleDefinition('news', 'news'))['published'];

    self::assertContains('boolean', (array) $field->getSchema()['type']);
  }

  public function testAChoice(): void
  {
    $field = $this->fields(new McpModuleDefinition('news', 'news'))['category'];

    self::assertSame(['string', 'null'], $field->getSchema()['type']);
    self::assertSame(['sport', 'culture', null], $field->getSchema()['enum']);
    self::assertSame('Values: sport (Sport), culture (Culture).', $field->getSchema()['description']);
  }

  public function testAnInteger(): void
  {
    $field = $this->fields(new McpModuleDefinition('news', 'news'))['views'];

    self::assertSame(['integer', 'null'], $field->getSchema()['type']);
  }

  public function testADate(): void
  {
    $field = $this->fields(new McpModuleDefinition('news', 'news'))['publishedAt'];

    self::assertSame(['string', 'null'], $field->getSchema()['type']);
    self::assertSame('Format: yyyy-MM-dd.', $field->getSchema()['description']);
  }

  public function testTheValuesReadAndSent(): void
  {
    $fields = $this->fields(new McpModuleDefinition('news', 'news'));
    $sanitizer = new WysiwygSanitizer();

    self::assertSame('1', $fields['published']->toSubmitted(true, $sanitizer));
    self::assertNull($fields['published']->toSubmitted(false, $sanitizer));
    self::assertSame('12', $fields['views']->toSubmitted(12, $sanitizer));
    self::assertNull($fields['category']->toSubmitted(null, $sanitizer));
    self::assertSame('<p>Hi</p>', $fields['content']->toSubmitted('<p onclick="x()">Hi<script>x()</script></p>', $sanitizer));
  }

  public function testAFormWithoutMapperIsRefused(): void
  {
    $form = $this->service(FormFactoryInterface::class)->createNamed('other', FormType::class);

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('The form "other" is not an Austral form (option "mapper").');
    $this->service(FieldSchemaFactory::class)->exposedFields(new McpModuleDefinition('news', 'news'), $form);
  }

  /**
   * fields
   *
   * @param McpModuleDefinition $definition
   *
   * @return array<string, ExposedField>
   */
  private function fields(McpModuleDefinition $definition): array
  {
    $module = $this->service(ModuleFactory::class)->create('news');
    $form = $this->service(FormPage::class)->createForm($module, Request::create('/mcp', 'POST'), new News());

    return $this->service(FieldSchemaFactory::class)->exposedFields($definition, $form);
  }
}
