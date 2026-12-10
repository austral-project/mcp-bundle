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
 * Austral Mcp OAuth Code Interface.
 *
 * An authorization code: used once, within a short time, by the client of its authorization, with the redirect URI
 * and the resource of the authorization request and the verifier of its PKCE challenge (S256). Only the SHA-256 of
 * the code is stored. It is kept used until it expires: a second use revokes its authorization.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface McpOAuthCodeInterface extends EntityInterface
{
  /**
   * getAuthorization
   *
   * @return McpOAuthAuthorizationInterface
   */
  public function getAuthorization(): McpOAuthAuthorizationInterface;

  /**
   * setAuthorization
   *
   * @param McpOAuthAuthorizationInterface $authorization
   *
   * @return $this
   */
  public function setAuthorization(McpOAuthAuthorizationInterface $authorization): self;

  /**
   * getCodeHash
   * SHA-256 of the code, hexadecimal.
   *
   * @return string
   */
  public function getCodeHash(): string;

  /**
   * setCodeHash
   *
   * @param string $codeHash
   *
   * @return $this
   */
  public function setCodeHash(string $codeHash): self;

  /**
   * getRedirectUri
   * Redirect URI of the authorization request, exactly as sent by the client.
   *
   * @return string
   */
  public function getRedirectUri(): string;

  /**
   * setRedirectUri
   *
   * @param string $redirectUri
   *
   * @return $this
   */
  public function setRedirectUri(string $redirectUri): self;

  /**
   * getCodeChallenge
   * PKCE challenge (S256) of the authorization request.
   *
   * @return string
   */
  public function getCodeChallenge(): string;

  /**
   * setCodeChallenge
   *
   * @param string $codeChallenge
   *
   * @return $this
   */
  public function setCodeChallenge(string $codeChallenge): self;

  /**
   * getScopes
   *
   * @return list<string>
   */
  public function getScopes(): array;

  /**
   * setScopes
   *
   * @param list<string> $scopes
   *
   * @return $this
   */
  public function setScopes(array $scopes): self;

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
   * getExpiresAt
   *
   * @return \DateTimeImmutable
   */
  public function getExpiresAt(): \DateTimeImmutable;

  /**
   * setExpiresAt
   *
   * @param \DateTimeImmutable $expiresAt
   *
   * @return $this
   */
  public function setExpiresAt(\DateTimeImmutable $expiresAt): self;

  /**
   * getUsedAt
   *
   * @return \DateTimeImmutable|null
   */
  public function getUsedAt(): ?\DateTimeImmutable;

  /**
   * setUsedAt
   *
   * @param \DateTimeImmutable|null $usedAt
   *
   * @return $this
   */
  public function setUsedAt(?\DateTimeImmutable $usedAt): self;
}
