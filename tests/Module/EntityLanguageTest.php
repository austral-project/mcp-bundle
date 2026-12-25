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

namespace Austral\McpBundle\Tests\Module;

use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\EntityLanguage;
use Austral\McpBundle\Tests\Fixtures\Entity\Page;
use Austral\McpBundle\Tests\Fixtures\Entity\PageTranslate;
use Austral\McpBundle\Tests\Fixtures\Security\User;
use Austral\McpBundle\Translation\McpTranslator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * Austral Entity Language Test.
 *
 * The language of a translated entity: the requested one only when the entity has a translation in it, else the
 * language of the user, else the reference translation; the check of the translation written (never a translation
 * made in memory by entity-translate-bundle for a language without translation).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EntityLanguageTest extends TestCase
{
  public function testTheRequestedLanguage(): void
  {
    self::assertSame('en', $this->language('fr')->resolve(self::page('fr', 'en'), 'en'));
  }

  public function testARequestedLanguageWithoutTranslationIsRefused(): void
  {
    try
    {
      $this->language('fr')->resolve(self::page('fr', 'it'), 'en');
      self::fail('A language without translation was accepted.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.language_unavailable', $exception->getMessageKey());
      self::assertSame(['%language%' => 'en', '%languages%' => 'fr, it'], $exception->getParameters());
    }
  }

  public function testALanguageOfAnEntityWithoutTranslationIsRefused(): void
  {
    $this->expectException(McpToolException::class);
    $this->expectExceptionMessage('mcp.errors.no_translation');
    $this->language('fr')->resolve(self::page(), 'fr');
  }

  public function testTheLanguageOfTheUserByDefault(): void
  {
    self::assertSame('en', $this->language('en')->resolve(self::page('fr', 'en'), null));
  }

  public function testTheReferenceTranslationWhenTheUserLanguageHasNone(): void
  {
    self::assertSame('fr', $this->language('de')->resolve(self::page('fr', 'en'), null));
    self::assertSame('fr', $this->language(null)->resolve(self::page('fr', 'en'), null));
    self::assertNull($this->language('fr')->resolve(self::page(), null));
  }

  public function testTheLanguageOfAList(): void
  {
    $language = $this->language('en');
    self::assertSame('fr', $language->preferred(self::page('fr', 'en'), 'fr'));
    self::assertSame('en', $language->preferred(self::page('fr', 'en'), 'it'));
    self::assertSame('fr', $language->preferred(self::page('fr'), 'it'));
  }

  public function testTheRequestedArgument(): void
  {
    self::assertSame('fr', EntityLanguage::requested(['language' => ' fr ']));
    self::assertNull(EntityLanguage::requested(['language' => '']));
    self::assertNull(EntityLanguage::requested(['language' => 12]));
    self::assertNull(EntityLanguage::requested([]));
  }

  public function testAnExistingTranslationIsAccepted(): void
  {
    $page = self::page('fr', 'en');
    $page->setCurrentLanguage('en');
    $page->__set('title', 'Changed');

    EntityLanguage::assertInTranslation($page, 'en');
    $translate = $page->getTranslateByLanguage('en');
    self::assertInstanceOf(PageTranslate::class, $translate);
    self::assertSame('Changed', $translate->getTitle());
  }

  public function testATranslationMadeInMemoryIsAnError(): void
  {
    // The language of the request (en) has no translation: entity-translate-bundle reads a copy of "fr"
    $page = self::page('fr');
    $page->setCurrentLanguage('en');
    self::assertSame('Title fr', $page->__get('title'));

    $this->expectException(\LogicException::class);
    EntityLanguage::assertInTranslation($page, 'en');
  }

  public function testATranslationMadeInMemoryIsNotWritten(): void
  {
    $page = self::page('fr');
    $page->setCurrentLanguage('en');

    $this->expectException(\LogicException::class);
    $this->expectExceptionMessage('the entity has no translation in the language "en"');
    $page->__set('title', 'Lost');
  }

  /**
   * language
   *
   * @param string|null $userLanguage Language of the user logged in, null for no user
   *
   * @return EntityLanguage
   */
  private function language(?string $userLanguage): EntityLanguage
  {
    $tokenStorage = new TokenStorage();
    if (null !== $userLanguage)
    {
      $user = new User();
      $user->setUsername('root')->setLanguage($userLanguage);
      $tokenStorage->setToken(new UsernamePasswordToken($user, 'austral_mcp', ['ROLE_ROOT']));
    }

    return new EntityLanguage($tokenStorage, new McpTranslator(new IdentityTranslator()));
  }

  /**
   * page
   *
   * @param string ...$languages Languages of the translations, the first one is the reference translation
   *
   * @return Page
   */
  private static function page(string ...$languages): Page
  {
    $page = new Page();
    foreach ($languages as $language)
    {
      $page->translate($language, "Title {$language}");
    }
    $page->setCurrentLanguage(null);

    return $page;
  }
}
