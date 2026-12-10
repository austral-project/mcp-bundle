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
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;

/**
 * Austral Mcp OAuth Authorization Interface.
 *
 * The consent of a user to a client (a "connected application"): the scopes granted and the MCP server (resource,
 * the audience of its tokens). Its codes and tokens are one family: revoking it revokes them all, and the reuse of
 * one of its codes or rotated refresh tokens revokes it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface McpOAuthAuthorizationInterface extends EntityInterface
{
  /**
   * getUser
   *
   * @return UserInterface
   */
  public function getUser(): UserInterface;

  /**
   * setUser
   *
   * @param UserInterface $user
   *
   * @return $this
   */
  public function setUser(UserInterface $user): self;

  /**
   * getClient
   *
   * @return McpOAuthClientInterface
   */
  public function getClient(): McpOAuthClientInterface;

  /**
   * setClient
   *
   * @param McpOAuthClientInterface $client
   *
   * @return $this
   */
  public function setClient(McpOAuthClientInterface $client): self;

  /**
   * getScopes
   * Scopes granted by the user (Scope::RESOURCE).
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
   * getResource
   * URL of the MCP server the tokens are for (RFC 8707).
   *
   * @return string
   */
  public function getResource(): string;

  /**
   * setResource
   *
   * @param string $resource
   *
   * @return $this
   */
  public function setResource(string $resource): self;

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
   * Date of the last call to the MCP server with one of its tokens (saved at most once a minute).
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

  /**
   * getRevokedAt
   *
   * @return \DateTimeImmutable|null
   */
  public function getRevokedAt(): ?\DateTimeImmutable;

  /**
   * setRevokedAt
   *
   * @param \DateTimeImmutable|null $revokedAt
   *
   * @return $this
   */
  public function setRevokedAt(?\DateTimeImmutable $revokedAt): self;

  /**
   * isActive
   * Not revoked.
   *
   * @return bool
   */
  public function isActive(): bool;
}
