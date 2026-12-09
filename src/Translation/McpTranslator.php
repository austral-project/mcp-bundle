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

namespace Austral\McpBundle\Translation;

use Austral\AdminBundle\Page\ListConfigurator;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Mcp Translator.
 *
 * The texts given to the AI, translated in the domain of the admin (the keys mcp.* of the bundle, the names of
 * the modules, the labels and helps of the fields).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpTranslator
{
  /**
   * Translation domain of the texts: the domain of the admin.
   */
  public const string DOMAIN = ListConfigurator::TRANSLATION_DOMAIN;

  /**
   * McpTranslator constructor
   *
   * @param TranslatorInterface $translator
   */
  public function __construct(private readonly TranslatorInterface $translator)
  {
  }

  /**
   * trans
   *
   * @param string                $key
   * @param array<string, string> $parameters
   * @param string|null           $domain     DOMAIN when null
   *
   * @return string
   */
  public function trans(string $key, array $parameters = [], ?string $domain = null): string
  {
    return $this->translator->trans($key, $parameters, $domain ?? self::DOMAIN);
  }
}
