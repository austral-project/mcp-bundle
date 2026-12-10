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

use Austral\McpBundle\Entity\Interfaces\McpOAuthClientInterface;

/**
 * Austral Authorization Request.
 *
 * An authorization request checked by the AuthorizationService: its client, its redirect URI (as sent by the
 * client, one of its registered URIs), its PKCE challenge (S256), the scopes of the MCP server it asks for, the
 * resource (the canonical URL of the MCP server) and its state, sent back as is.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class AuthorizationRequest
{
  /**
   * The only method of PKCE accepted ("plain" is refused).
   */
  public const string CODE_CHALLENGE_METHOD = 'S256';

  /**
   * AuthorizationRequest constructor
   *
   * @param McpOAuthClientInterface $client
   * @param string                  $redirectUri
   * @param string                  $codeChallenge
   * @param list<string>            $scopes        Scopes of the MCP server asked for (Scope::RESOURCE)
   * @param string                  $resource
   * @param string|null             $state
   */
  public function __construct(
    public McpOAuthClientInterface $client,
    public string $redirectUri,
    public string $codeChallenge,
    public array $scopes,
    public string $resource,
    public ?string $state,
  ) {
  }

  /**
   * parameters
   * The parameters of the request, as the form of the consent sends them again.
   *
   * @return array<string, string>
   */
  public function parameters(): array
  {
    return array_filter([
      'response_type' => 'code',
      'client_id' => $this->client->getClientId(),
      'redirect_uri' => $this->redirectUri,
      'code_challenge' => $this->codeChallenge,
      'code_challenge_method' => self::CODE_CHALLENGE_METHOD,
      'scope' => Scope::format($this->scopes),
      'resource' => $this->resource,
      'state' => $this->state,
    ], static fn (?string $value): bool => null !== $value);
  }
}
