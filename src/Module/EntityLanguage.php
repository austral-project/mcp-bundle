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
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Translation\McpTranslator;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Austral Entity Language.
 *
 * The language of the content of a translated entity (TranslateMasterInterface) read or changed by a tool of an MCP
 * module. The language of the request of an MCP call (its locale, set on the entity when it is loaded by
 * entity-translate-bundle) says nothing about the content: the language is chosen by the argument "language" of
 * the tool, else it is the language of the user when the entity has a translation in it, else the language of the
 * reference translation of the entity (getTranslateReferent()). It is then applied explicitly: the module of the
 * admin gets it (ModuleContext::withLanguage(), FormPage::createForm() sets it on the entity) and the entity too
 * (setCurrentLanguage()). Only an existing translation is read or changed: creating a translation is not possible
 * yet with the tools.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class EntityLanguage
{
  /**
   * Argument of the tools <module>_list, <module>_get and <module>_update of a translated module.
   */
  public const string ARGUMENT = 'language';

  /**
   * Characters of a language, at most.
   */
  public const int MAX_LENGTH = 10;

  /**
   * EntityLanguage constructor
   *
   * @param TokenStorageInterface $tokenStorage
   * @param McpTranslator         $translator
   */
  public function __construct(
    private readonly TokenStorageInterface $tokenStorage,
    private readonly McpTranslator $translator,
  ) {
  }

  /**
   * argumentSchema
   * JSON Schema of the argument "language" of a tool.
   *
   * @param string                $descriptionKey Translation key of its description
   * @param array<string, string> $parameters     Parameters of the translation
   *
   * @return array<string, mixed>
   */
  public function argumentSchema(string $descriptionKey, array $parameters = []): array
  {
    return [
      'type' => 'string',
      'minLength' => 2,
      'maxLength' => self::MAX_LENGTH,
      'description' => $this->translator->trans($descriptionKey, $parameters),
    ];
  }

  /**
   * requested
   * The language given in the arguments of a call, null when none is given.
   *
   * @param array<string, mixed> $arguments
   *
   * @return string|null
   */
  public static function requested(array $arguments): ?string
  {
    $language = $arguments[self::ARGUMENT] ?? null;

    return \is_string($language) && '' !== trim($language) ? trim($language) : null;
  }

  /**
   * resolve
   * The language in which an entity is read or changed: the requested one, which must have a translation, else
   * the default one (defaultLanguage()).
   *
   * @param TranslateMasterInterface<object> $object
   * @param string|null                      $requested Language given by the AI, null when none is given
   *
   * @return string|null Null only when the entity has no translation and no language is requested
   *
   * @throws McpToolException when the requested language has no translation for this entity
   */
  public function resolve(TranslateMasterInterface $object, ?string $requested): ?string
  {
    if (null === $requested)
    {
      return $this->defaultLanguage($object);
    }
    $languages = self::languages($object);
    if (!\in_array($requested, $languages, true))
    {
      throw new McpToolException([] !== $languages ? 'mcp.errors.language_unavailable' : 'mcp.errors.no_translation', ['%language%' => $requested, '%languages%' => implode(', ', $languages)]);
    }

    return $requested;
  }

  /**
   * preferred
   * The language of an entity of a list: the requested one when the entity has a translation in it, else the
   * default one (defaultLanguage()). Never refused: a list shows every entity.
   *
   * @param TranslateMasterInterface<object> $object
   * @param string|null                      $requested Language given by the AI, null when none is given
   *
   * @return string|null Null when the entity has no translation
   */
  public function preferred(TranslateMasterInterface $object, ?string $requested): ?string
  {
    return null !== $requested && \in_array($requested, self::languages($object), true) ? $requested : $this->defaultLanguage($object);
  }

  /**
   * defaultLanguage
   * The language of the user when the entity has a translation in it, else the language of the reference
   * translation of the entity.
   *
   * @param TranslateMasterInterface<object> $object
   *
   * @return string|null Null when the entity has no translation
   */
  public function defaultLanguage(TranslateMasterInterface $object): ?string
  {
    $user = $this->tokenStorage->getToken()?->getUser();
    $language = $user instanceof UserInterface ? $user->getLanguage() : null;
    if (null !== $language && \in_array($language, self::languages($object), true))
    {
      return $language;
    }

    return $object->getTranslateReferent()?->getLanguage();
  }

  /**
   * apply
   * Reads or changes an entity of a translated module in a language: the language is set on the entity and on a
   * copy of the context (its module of the admin).
   *
   * @param ModuleContext $context
   * @param object        $object
   * @param string|null   $language
   *
   * @return ModuleContext The context of the language, $context itself when the entity is not translated or no
   *                       language is given
   */
  public static function apply(ModuleContext $context, object $object, ?string $language): ModuleContext
  {
    if (!$object instanceof TranslateMasterInterface || null === $language)
    {
      return $context;
    }
    $object->setCurrentLanguage($language);

    return $context->withLanguage($language);
  }

  /**
   * applyToModule
   * apply() for an extra action, which gets the module of the admin instead of a ModuleContext: the language is set
   * on the entity and on a copy of the module (FormPage::createForm() applies it to the entity).
   *
   * @param Module      $module
   * @param object      $object
   * @param string|null $language
   *
   * @return Module The module of the language, $module itself when the entity is not translated or no language is
   *                given
   */
  public static function applyToModule(Module $module, object $object, ?string $language): Module
  {
    if (!$object instanceof TranslateMasterInterface || null === $language)
    {
      return $module;
    }
    $object->setCurrentLanguage($language);

    return $module->withLanguage($language);
  }

  /**
   * languages
   * The languages of the existing translations of an entity.
   *
   * @param TranslateMasterInterface<object> $object
   *
   * @return list<string>
   */
  public static function languages(TranslateMasterInterface $object): array
  {
    return array_values(array_map(\strval(...), $object->getLanguages()));
  }

  /**
   * assertInTranslation
   * Checks, before and after a save, that the values are written into an existing translation of the entity, in
   * the language of the call: entity-translate-bundle writes into a translation made in memory (a copy of the
   * reference one, never added to the entity, never saved) when the current language has no translation.
   *
   * @param TranslateMasterInterface<object> $object
   * @param string                           $language
   *
   * @return void
   *
   * @throws \LogicException when the current translation of the entity is not one of its saved translations
   */
  public static function assertInTranslation(TranslateMasterInterface $object, string $language): void
  {
    $translate = $object->getTranslateCurrent();
    if (null === $translate || $translate->getLanguage() !== $language || !$object->getTranslates()->contains($translate))
    {
      throw new \LogicException(\sprintf('The values of the entity "%s" are written into a translation "%s" that is not one of its translations: they would not be saved.', $object::class, $language));
    }
  }
}
