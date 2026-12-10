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

/**
 * Austral Redirect Uri Policy.
 *
 * The redirect URIs the authorization server accepts, at the registration of a client and at each authorization
 * request (the list of the hosts may have changed since the registration):
 *
 *   - an absolute URL, HTTPS, or HTTP on a loopback host; no fragment, no user;
 *   - its host is in austral_mcp.oauth.allowed_redirect_hosts (claude.ai, chatgpt.com, localhost and 127.0.0.1 by
 *     default), compared in lower case, without the port. The IPv6 loopback ([::1]) is not in the default list: a
 *     site adds "[::1]" to the list to accept it.
 *
 * At the authorization, the redirect URI must be one of the URIs registered by the client, exactly; for a loopback
 * host, the port is not compared (RFC 8252, section 7.3: a native client, as Claude Code, listens on a port chosen at
 * each connection).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RedirectUriPolicy
{
  /**
   * Characters of a redirect URI, at most.
   */
  public const int MAX_LENGTH = 2000;

  /**
   * Hosts allowed, in lower case.
   *
   * @var list<string>
   */
  private readonly array $allowedHosts;

  /**
   * RedirectUriPolicy constructor
   *
   * @param list<string> $allowedHosts austral_mcp.oauth.allowed_redirect_hosts
   */
  public function __construct(array $allowedHosts = [])
  {
    $this->allowedHosts = array_values(array_unique(array_map(static fn (string $host): string => strtolower(trim($host)), $allowedHosts)));
  }

  /**
   * isAllowed
   * Whether a redirect URI can be registered or used.
   *
   * @param string $uri
   *
   * @return bool
   */
  public function isAllowed(string $uri): bool
  {
    $parts = self::parse($uri);
    if (null === $parts)
    {
      return false;
    }
    if ('https' !== $parts['scheme'] && !('http' === $parts['scheme'] && OAuthEndpoints::isLoopbackHost($parts['host'])))
    {
      return false;
    }

    return \in_array($parts['host'], $this->allowedHosts, true);
  }

  /**
   * matches
   * Whether the redirect URI of an authorization request is a redirect URI registered by the client.
   *
   * @param string $registered
   * @param string $requested
   *
   * @return bool
   */
  public static function matches(string $registered, string $requested): bool
  {
    if ($registered === $requested)
    {
      return true;
    }
    $expected = self::parse($registered);
    $actual = self::parse($requested);
    if (null === $expected || null === $actual || !OAuthEndpoints::isLoopbackHost($expected['host']))
    {
      return false;
    }
    // A loopback host: everything but the port
    unset($expected['port'], $actual['port']);

    return $expected === $actual;
  }

  /**
   * host
   * The host of a redirect URI, shown to the user who gives his consent.
   *
   * @param string $uri
   *
   * @return string
   */
  public static function host(string $uri): string
  {
    return self::parse($uri)['host'] ?? '';
  }

  /**
   * isLoopback
   *
   * @param string $uri
   *
   * @return bool
   */
  public static function isLoopback(string $uri): bool
  {
    $parts = self::parse($uri);

    return null !== $parts && OAuthEndpoints::isLoopbackHost($parts['host']);
  }

  /**
   * parse
   *
   * @param string $uri
   *
   * @return array{scheme: string, host: string, port: int|null, path: string, query: string|null}|null Null for an URI
   *                                                                                                    that is not valid
   */
  private static function parse(string $uri): ?array
  {
    if ('' === $uri || \strlen($uri) > self::MAX_LENGTH || 1 === preg_match('/[\x00-\x20\x7f\\\\#]/', $uri))
    {
      return null;
    }
    $parts = parse_url($uri);
    if (false === $parts || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']))
    {
      return null;
    }

    return [
      'scheme' => strtolower($parts['scheme']),
      'host' => strtolower($parts['host']),
      'port' => $parts['port'] ?? null,
      'path' => $parts['path'] ?? '',
      'query' => $parts['query'] ?? null,
    ];
  }
}
