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

namespace Austral\McpBundle\Entity\Interfaces;

use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Mcp OAuth Client Interface.
 *
 * A client of the authorization server of the MCP server (the connector of an AI): a public client, without secret
 * (token_endpoint_auth_method "none", PKCE). Registered by Dynamic Client Registration (RFC 7591, source "dcr");
 * "cimd" is kept for the Client ID Metadata Documents.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface McpOAuthClientInterface extends EntityInterface
{
  /**
   * Registered by Dynamic Client Registration (RFC 7591).
   */
  public const string SOURCE_DCR = 'dcr';

  /**
   * Described by a Client ID Metadata Document.
   */
  public const string SOURCE_CIMD = 'cimd';

  /**
   * getClientId
   * Identifier given to the client (client_id).
   *
   * @return string
   */
  public function getClientId(): string;

  /**
   * setClientId
   *
   * @param string $clientId
   *
   * @return $this
   */
  public function setClientId(string $clientId): self;

  /**
   * getClientName
   * Name given by the client itself (client_name), not verified.
   *
   * @return string|null
   */
  public function getClientName(): ?string;

  /**
   * setClientName
   *
   * @param string|null $clientName
   *
   * @return $this
   */
  public function setClientName(?string $clientName): self;

  /**
   * getRedirectUris
   *
   * @return list<string>
   */
  public function getRedirectUris(): array;

  /**
   * setRedirectUris
   *
   * @param list<string> $redirectUris
   *
   * @return $this
   */
  public function setRedirectUris(array $redirectUris): self;

  /**
   * getGrantTypes
   *
   * @return list<string>
   */
  public function getGrantTypes(): array;

  /**
   * setGrantTypes
   *
   * @param list<string> $grantTypes
   *
   * @return $this
   */
  public function setGrantTypes(array $grantTypes): self;

  /**
   * hasGrantType
   *
   * @param string $grantType
   *
   * @return bool
   */
  public function hasGrantType(string $grantType): bool;

  /**
   * getSource
   * How the client was registered: SOURCE_DCR or SOURCE_CIMD.
   *
   * @return string
   */
  public function getSource(): string;

  /**
   * setSource
   *
   * @param string $source
   *
   * @return $this
   */
  public function setSource(string $source): self;

  /**
   * getCreatedAt
   *
   * @return \DateTimeImmutable
   */
  public function getCreatedAt(): \DateTimeImmutable;

  /**
   * setCreatedAt
   *
   * @param \DateTimeImmutable $createdAt
   *
   * @return $this
   */
  public function setCreatedAt(\DateTimeImmutable $createdAt): self;

  /**
   * getLastUsedAt
   * Date of the last authorization or token of the client.
   *
   * @return \DateTimeImmutable|null
   */
  public function getLastUsedAt(): ?\DateTimeImmutable;

  /**
   * setLastUsedAt
   *
   * @param \DateTimeImmutable|null $lastUsedAt
   *
   * @return $this
   */
  public function setLastUsedAt(?\DateTimeImmutable $lastUsedAt): self;
}
