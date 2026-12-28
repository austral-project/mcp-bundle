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

use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Scope.
 *
 * The scopes of the MCP server, on top of the rights of the user in the admin (never more):
 *
 *   - mcp:read: the tools that read (<module>_list, <module>_get, the extra actions implementing
 *     McpReadOnlyModuleActionInterface, the tools implementing McpReadOnlyToolInterface);
 *   - mcp:write: every tool, the tools that change the content included (<module>_update, the other extra actions,
 *     the other tools without module). It includes mcp:read (a broader scope implies the narrower one, as the MCP
 *     specification asks).
 *
 * offline_access is announced by the authorization server only (a client asks for it to get a refresh token), never
 * by the protected resource. The scopes granted to the request (the token that authenticated it) are an attribute of
 * the request, set by the token handlers: a personal access token has every scope; a request without the attribute
 * (authenticated by another authenticator of the application) is not restricted by the scopes.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class Scope
{
  public const string READ = 'mcp:read';

  public const string WRITE = 'mcp:write';

  public const string OFFLINE_ACCESS = 'offline_access';

  /**
   * Scopes of the MCP server (the protected resource), from the narrowest.
   */
  public const array RESOURCE = [self::READ, self::WRITE];

  /**
   * Scopes known by the authorization server.
   */
  public const array SUPPORTED = [self::READ, self::WRITE, self::OFFLINE_ACCESS];

  /**
   * Attribute of the request with the scopes granted to it (list<string>).
   */
  public const string ATTRIBUTE = '_austral_mcp_scopes';

  /**
   * parse
   * Scopes of a "scope" parameter (RFC 6749, section 3.3): separated by spaces, each one once.
   *
   * @param string $scope
   *
   * @return list<string>
   */
  public static function parse(string $scope): array
  {
    $scopes = [];
    foreach (explode(' ', $scope) as $value)
    {
      if ('' !== $value && !\in_array($value, $scopes, true))
      {
        $scopes[] = $value;
      }
    }

    return $scopes;
  }

  /**
   * format
   *
   * @param list<string> $scopes
   *
   * @return string Scopes separated by spaces
   */
  public static function format(array $scopes): string
  {
    return implode(' ', $scopes);
  }

  /**
   * resourceScopes
   * The scopes of the MCP server among some scopes, in the order of RESOURCE (offline_access and the unknown
   * scopes aside).
   *
   * @param list<string> $scopes
   *
   * @return list<string>
   */
  public static function resourceScopes(array $scopes): array
  {
    return array_values(array_filter(self::RESOURCE, static fn (string $scope): bool => \in_array($scope, $scopes, true)));
  }

  /**
   * grants
   * Whether some scopes allow what a scope allows: mcp:write includes mcp:read.
   *
   * @param list<string> $granted
   * @param string       $required
   *
   * @return bool
   */
  public static function grants(array $granted, string $required): bool
  {
    return \in_array($required, $granted, true) || (self::READ === $required && \in_array(self::WRITE, $granted, true));
  }

  /**
   * fromRequest
   * The scopes granted to the request by its token.
   *
   * @param Request|null $request
   *
   * @return list<string>|null Null when the request is not restricted by the scopes
   */
  public static function fromRequest(?Request $request): ?array
  {
    $scopes = $request?->attributes->get(self::ATTRIBUTE);
    if (!\is_array($scopes))
    {
      return null;
    }

    return array_values(array_filter($scopes, 'is_string'));
  }
}
