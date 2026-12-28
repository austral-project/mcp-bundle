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

namespace Austral\McpBundle\Tests\Module\Action;

use Austral\AdminBundle\Module\ModuleFactory;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\EntityLanguage;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Tests\Fixtures\Entity\Page;
use Austral\McpBundle\Tests\Fixtures\Entity\PageTranslate;
use Austral\McpBundle\Tests\Fixtures\McpKernel;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Austral Translated Module Test.
 *
 * The tools of the module "page", whose entity is translated (entity-translate-bundle): the argument "language",
 * the default language (the one of the user when the page has it, else the reference translation), the language
 * read and the languages of the page in the results, the update saved in the translation of the language (read
 * again from a new request, the other translations unchanged), a language without translation refused without
 * saving anything. The request of the MCP calls is in "en" (its locale, set on the entities when they are loaded),
 * as on a site whose default locale is "en".
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TranslatedModuleTest extends McpTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function mcpModules(): array
  {
    return McpKernel::MODULES + ['page' => McpKernel::PAGE_MODULE];
  }

  public function testOnlyTheToolsOfATranslatedModuleHaveALanguage(): void
  {
    $this->login('root');

    foreach (['page_list', 'page_get', 'page_update'] as $name)
    {
      $definition = $this->tool($name)->getDefinition();
      self::assertArrayHasKey('language', $definition->inputSchema['properties'], $name);
      self::assertSame('string', $definition->inputSchema['properties']['language']['type']);
      self::assertStringContainsString('reference translation', $definition->inputSchema['properties']['language']['description']);
      self::assertNotContains('language', $definition->inputSchema['required'] ?? [], $name);
    }
    self::assertStringContainsString('creating a translation is not possible yet', (string) $this->tool('page_update')->getDefinition()->description);
    $output = $this->tool('page_get')->getDefinition()->outputSchema;
    self::assertNotNull($output);
    self::assertSame(['id', 'label', 'language', 'languages', 'fields'], $output['required']);

    foreach (['news_list', 'news_get', 'news_update'] as $name)
    {
      $definition = $this->tool($name)->getDefinition();
      self::assertArrayNotHasKey('language', $definition->inputSchema['properties'], $name);
    }
    $output = $this->tool('news_get')->getDefinition()->outputSchema;
    self::assertNotNull($output);
    self::assertArrayNotHasKey('language', $output['properties']);
  }

  public function testTheLanguageOfTheUserIsReadByDefault(): void
  {
    $page = $this->page(['fr' => 'Bonjour', 'en' => 'Hello']);
    $this->setUserLanguage('root', 'fr');
    $this->login('root');

    $result = $this->tool('page_get')->execute(['id' => $page->getId()]);

    self::assertIsArray($result);
    self::assertSame('fr', $result['language'] ?? null);
    self::assertSame(['en', 'fr'], $result['languages'] ?? null);
    self::assertSame('Bonjour', $result['label']);
    self::assertEquals(['name' => 'home', 'title' => 'Bonjour', 'content' => 'Contenu Bonjour'], $result['fields']);
  }

  public function testTheReferenceTranslationIsReadWhenTheUserLanguageHasNone(): void
  {
    $page = $this->page(['fr' => 'Bonjour']);
    $this->setUserLanguage('root', 'en');
    $this->login('root');

    $result = $this->tool('page_get')->execute(['id' => $page->getId()]);

    self::assertIsArray($result);
    self::assertSame('fr', $result['language'] ?? null);
    self::assertSame(['fr'], $result['languages'] ?? null);
    self::assertIsArray($result['fields']);
    self::assertSame('Bonjour', $result['fields']['title']);
  }

  public function testALanguageIsRead(): void
  {
    $page = $this->page(['fr' => 'Bonjour', 'en' => 'Hello']);
    $this->setUserLanguage('root', 'en');
    $this->login('root');

    $result = $this->tool('page_get')->execute(['id' => $page->getId(), 'language' => 'fr']);

    self::assertIsArray($result);
    self::assertSame('fr', $result['language'] ?? null);
    self::assertIsArray($result['fields']);
    self::assertSame('Bonjour', $result['fields']['title']);
  }

  public function testALanguageWithoutTranslationIsNotRead(): void
  {
    $page = $this->page(['fr' => 'Bonjour']);
    $this->login('root');

    try
    {
      $this->tool('page_get')->execute(['id' => $page->getId(), 'language' => 'en']);
      self::fail('A language without translation was read.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.language_unavailable', $exception->getMessageKey());
      self::assertSame(['%language%' => 'en', '%languages%' => 'fr'], $exception->getParameters());
    }
  }

  public function testTheUpdateIsSavedInTheReferenceTranslationWhenTheUserLanguageHasNone(): void
  {
    // The case of the bug: the request is in "en", the page has only "fr"
    $page = $this->page(['fr' => 'Bonjour']);
    $id = $page->getId();
    $this->setUserLanguage('root', 'en');
    $this->login('root');

    $result = $this->tool('page_update')->execute(['id' => $id, 'fields' => ['title' => 'Bonsoir']]);

    // A new request, the page reloaded from the database
    $this->doctrine()->clear();
    $this->login('root');
    $saved = $this->reloadPage($id);
    self::assertSame(['fr'], $saved->getLanguages());
    self::assertSame('Bonsoir', $this->translation($saved, 'fr')->getTitle());
    $read = $this->tool('page_get')->execute(['id' => $id]);
    self::assertIsArray($read);
    self::assertIsArray($read['fields']);
    self::assertSame('Bonsoir', $read['fields']['title']);
    self::assertIsArray($result);
    self::assertSame('fr', $result['language'] ?? null);
  }

  public function testTheUpdateIsSavedInTheLanguageAndTheOtherOneIsUnchanged(): void
  {
    $page = $this->page(['fr' => 'Bonjour', 'en' => 'Hello']);
    $id = $page->getId();
    $this->setUserLanguage('root', 'en');
    $this->login('root');

    $result = $this->tool('page_update')->execute(['id' => $id, 'language' => 'fr', 'fields' => ['title' => 'Bonsoir', 'name' => 'welcome']]);

    $this->doctrine()->clear();
    $this->login('root');
    $saved = $this->reloadPage($id);
    self::assertSame('welcome', $saved->getName());
    self::assertSame('Bonsoir', $this->translation($saved, 'fr')->getTitle());
    self::assertSame('Contenu Bonjour', $this->translation($saved, 'fr')->getContent());
    self::assertSame('Hello', $this->translation($saved, 'en')->getTitle());
    self::assertSame('Contenu Hello', $this->translation($saved, 'en')->getContent());
    $read = $this->tool('page_get')->execute(['id' => $id, 'language' => 'fr']);
    self::assertIsArray($read);
    self::assertIsArray($read['fields']);
    self::assertSame('Bonsoir', $read['fields']['title']);
    self::assertIsArray($result);
    self::assertSame('fr', $result['language'] ?? null);
    self::assertSame(['en', 'fr'], $result['languages'] ?? null);
  }

  public function testAnUpdateInALanguageWithoutTranslationIsRefusedAndNothingIsSaved(): void
  {
    $page = $this->page(['fr' => 'Bonjour']);
    $id = $page->getId();
    $this->login('root');

    try
    {
      $this->tool('page_update')->execute(['id' => $id, 'language' => 'en', 'fields' => ['title' => 'Hello', 'name' => 'welcome']]);
      self::fail('An update in a language without translation was accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.language_unavailable', $exception->getMessageKey());
      self::assertSame(['%language%' => 'en', '%languages%' => 'fr'], $exception->getParameters());
    }
    $this->doctrine()->flush();
    $this->doctrine()->clear();
    $saved = $this->reloadPage($id);
    self::assertSame('home', $saved->getName());
    self::assertSame(['fr'], $saved->getLanguages());
    self::assertSame('Bonjour', $this->translation($saved, 'fr')->getTitle());
  }

  public function testTheListGivesTheLanguagesOfEachPage(): void
  {
    $both = $this->page(['fr' => 'Bonjour', 'en' => 'Hello']);
    $french = $this->page(['fr' => 'Salut']);
    $this->setUserLanguage('root', 'en');
    $this->login('root');

    $items = $this->listItems(['language' => 'fr']);
    self::assertSame(['label' => 'Bonjour', 'language' => 'fr', 'languages' => ['en', 'fr']], $items[$both->getId()]);
    self::assertSame(['label' => 'Salut', 'language' => 'fr', 'languages' => ['fr']], $items[$french->getId()]);

    // By default, the language of the user, else the reference translation
    $items = $this->listItems([]);
    self::assertSame(['label' => 'Hello', 'language' => 'en', 'languages' => ['en', 'fr']], $items[$both->getId()]);
    self::assertSame(['label' => 'Salut', 'language' => 'fr', 'languages' => ['fr']], $items[$french->getId()]);
  }

  public function testTheLanguageIsAppliedToAModule(): void
  {
    $page = $this->page(['fr' => 'Bonjour', 'en' => 'Hello']);
    $this->login('root');
    $module = $this->service(ModuleFactory::class)->create('page');
    $request = $this->service(RequestStack::class)->getCurrentRequest();
    self::assertNotNull($request);
    $page = $this->service(ModuleEntities::class)->findInModule($module, $request, (string) $page->getId());
    self::assertInstanceOf(Page::class, $page);

    // For an extra action, which gets the module of the admin (McpModuleActionInterface::execute())
    $translated = EntityLanguage::applyToModule($module, $page, 'en');
    self::assertSame('en', $translated->getLanguage());
    self::assertNull($module->getLanguage(), 'A copy of the module.');
    self::assertSame('en', $page->getTranslateCurrent()?->getLanguage());
    self::assertSame('Hello', $this->service(ModuleEntities::class)->formInModule($translated, $request, $page)->get('title')->getData());
    self::assertSame($module, EntityLanguage::applyToModule($module, $page, null));
    self::assertSame($module, EntityLanguage::applyToModule($module, new \stdClass(), 'en'));
  }

  /**
   * page
   * A page saved with its translations, the first one is the reference translation.
   *
   * @param array<string, string> $titles Titles by language
   *
   * @return Page
   */
  private function page(array $titles): Page
  {
    $page = new Page();
    $page->setName('home');
    foreach ($titles as $language => $title)
    {
      $page->translate($language, $title, "Contenu {$title}");
    }
    $this->doctrine()->persist($page);
    $this->doctrine()->flush();
    $this->doctrine()->clear();

    return $page;
  }

  /**
   * reloadPage
   * The page as saved in the database.
   *
   * @param string $id
   *
   * @return Page
   */
  private function reloadPage(string $id): Page
  {
    $page = $this->doctrine()->find(Page::class, $id);
    self::assertInstanceOf(Page::class, $page);

    return $page;
  }

  /**
   * translation
   *
   * @param Page   $page
   * @param string $language
   *
   * @return PageTranslate
   */
  private function translation(Page $page, string $language): PageTranslate
  {
    $translate = $page->getTranslateByLanguage($language);
    self::assertInstanceOf(PageTranslate::class, $translate);

    return $translate;
  }

  /**
   * setUserLanguage
   *
   * @param string $username
   * @param string $language
   *
   * @return void
   */
  private function setUserLanguage(string $username, string $language): void
  {
    $this->findUser($username)->setLanguage($language);
    $this->doctrine()->flush();
  }

  /**
   * listItems
   * The items of page_list, by id, without their id.
   *
   * @param array<string, mixed> $arguments
   *
   * @return array<string, array<string, mixed>>
   */
  private function listItems(array $arguments): array
  {
    $result = $this->tool('page_list')->execute($arguments);
    self::assertIsArray($result);
    self::assertIsArray($result['items']);
    $items = [];
    foreach ($result['items'] as $item)
    {
      self::assertIsArray($item);
      self::assertIsString($item['id']);
      $items[$item['id']] = array_diff_key($item, ['id' => true]);
    }

    return $items;
  }
}
