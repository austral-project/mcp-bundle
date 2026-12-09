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
 * Austral Mcp Access Token Interface.
 *
 * Personal access token of a user to the MCP server. Only the SHA-256 hash of the token is stored, with a prefix
 * to recognize it; the token itself is shown once, when it is created.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface McpAccessTokenInterface extends EntityInterface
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
   * getName
   * Name given by the user (the AI or the device that uses the token).
   *
   * @return string
   */
  public function getName(): string;

  /**
   * setName
   *
   * @param string $name
   *
   * @return $this
   */
  public function setName(string $name): self;

  /**
   * getTokenHash
   * SHA-256 of the token, hexadecimal.
   *
   * @return string
   */
  public function getTokenHash(): string;

  /**
   * setTokenHash
   *
   * @param string $tokenHash
   *
   * @return $this
   */
  public function setTokenHash(string $tokenHash): self;

  /**
   * getTokenPrefix
   * Beginning of the token, to recognize it in a list.
   *
   * @return string
   */
  public function getTokenPrefix(): string;

  /**
   * setTokenPrefix
   *
   * @param string $tokenPrefix
   *
   * @return $this
   */
  public function setTokenPrefix(string $tokenPrefix): self;

  /**
   * getCreatedAt
   *
   * @return \DateTimeImmutable
   */
  public function getCreatedAt(): \DateTimeImmutable;

  /**
   * setCreatedAt
   * The date of the clock of the application (the command that creates the token), the date of the construction
   * of the entity by default.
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
   * getLastUsedAt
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
   * isValid
   * Neither revoked nor expired at this date.
   *
   * @param \DateTimeImmutable $now
   *
   * @return bool
   */
  public function isValid(\DateTimeImmutable $now): bool;
}
