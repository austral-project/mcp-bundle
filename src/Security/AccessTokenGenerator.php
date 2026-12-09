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

namespace Austral\McpBundle\Security;

use Random\RandomException;

/**
 * Austral Access Token Generator.
 *
 * The personal tokens of the MCP server: PREFIX followed by 32 random bytes (random_bytes) in hexadecimal. The
 * prefix makes a leaked token easy to recognize (secret scanners); only the SHA-256 of the token is stored.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccessTokenGenerator
{
  /**
   * Beginning of every token.
   */
  public const string PREFIX = 'austral_mcp_';

  /**
   * Random bytes of a token.
   */
  public const int BYTES = 32;

  /**
   * Characters of the token kept to recognize it (prefix included).
   */
  public const int DISPLAY_LENGTH = 16;

  /**
   * generate
   *
   * @return string A new token, to show once
   *
   * @throws RandomException when no source of randomness is available
   */
  public function generate(): string
  {
    return self::PREFIX.bin2hex(random_bytes(self::BYTES));
  }

  /**
   * hash
   *
   * @param string $token
   *
   * @return string SHA-256 of the token, hexadecimal
   */
  public function hash(#[\SensitiveParameter] string $token): string
  {
    return hash('sha256', $token);
  }

  /**
   * displayPrefix
   *
   * @param string $token
   *
   * @return string Beginning of the token, kept to recognize it
   */
  public function displayPrefix(#[\SensitiveParameter] string $token): string
  {
    return substr($token, 0, self::DISPLAY_LENGTH);
  }

  /**
   * isWellFormed
   *
   * @param string $token
   *
   * @return bool
   */
  public function isWellFormed(#[\SensitiveParameter] string $token): bool
  {
    return 1 === preg_match('/^'.preg_quote(self::PREFIX, '/').'[0-9a-f]{'.(self::BYTES * 2).'}$/D', $token);
  }
}
