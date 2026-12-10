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

namespace Austral\McpBundle\OAuth;

use Random\RandomException;

/**
 * Austral OAuth Token Generator.
 *
 * The secrets of the authorization server: opaque random values (32 bytes of random_bytes in hexadecimal) after a
 * prefix that tells what they are (and makes a leaked one easy to recognize): access token, refresh token,
 * authorization code. Only their SHA-256 is stored. The identifiers of the clients have their own prefix too; they
 * are not secrets.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthTokenGenerator
{
  /**
   * Beginning of an access token (the personal tokens begin with AccessTokenGenerator::PREFIX).
   */
  public const string PREFIX_ACCESS = 'austral_oat_';

  /**
   * Beginning of a refresh token.
   */
  public const string PREFIX_REFRESH = 'austral_ort_';

  /**
   * Beginning of an authorization code.
   */
  public const string PREFIX_CODE = 'austral_oac_';

  /**
   * Beginning of the identifier of a client.
   */
  public const string PREFIX_CLIENT = 'austral_ocl_';

  /**
   * Random bytes of a secret.
   */
  public const int BYTES = 32;

  /**
   * Random bytes of the identifier of a client.
   */
  public const int CLIENT_BYTES = 16;

  /**
   * Characters of a token kept to recognize it (prefix included).
   */
  public const int DISPLAY_LENGTH = 16;

  /**
   * generate
   *
   * @param string $prefix One of the PREFIX_* constants
   *
   * @return string A new secret
   *
   * @throws RandomException when no source of randomness is available
   */
  public function generate(string $prefix): string
  {
    return $prefix.bin2hex(random_bytes(self::BYTES));
  }

  /**
   * clientId
   *
   * @return string A new identifier of a client
   *
   * @throws RandomException when no source of randomness is available
   */
  public function clientId(): string
  {
    return self::PREFIX_CLIENT.bin2hex(random_bytes(self::CLIENT_BYTES));
  }

  /**
   * hash
   *
   * @param string $secret
   *
   * @return string SHA-256 of the secret, hexadecimal
   */
  public function hash(#[\SensitiveParameter] string $secret): string
  {
    return hash('sha256', $secret);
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
   * @param string $secret
   * @param string $prefix One of the PREFIX_* constants of a secret
   *
   * @return bool
   */
  public function isWellFormed(#[\SensitiveParameter] string $secret, string $prefix): bool
  {
    return 1 === preg_match('/^'.preg_quote($prefix, '/').'[0-9a-f]{'.(self::BYTES * 2).'}$/D', $secret);
  }
}
