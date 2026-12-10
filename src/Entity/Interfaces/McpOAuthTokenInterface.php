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
 * Austral Mcp OAuth Token Interface.
 *
 * An access token or a refresh token of an authorization: opaque, only its SHA-256 and a prefix to recognize it are
 * stored. A refresh token is used once (rotation): it is kept used until it expires, and a second use revokes its
 * authorization (the family of its tokens).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface McpOAuthTokenInterface extends EntityInterface
{
  public const string TYPE_ACCESS = 'access';

  public const string TYPE_REFRESH = 'refresh';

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
   * getType
   * TYPE_ACCESS or TYPE_REFRESH.
   *
   * @return string
   */
  public function getType(): string;

  /**
   * setType
   *
   * @param string $type
   *
   * @return $this
   */
  public function setType(string $type): self;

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
   * Beginning of the token, to recognize it.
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
   * getScopes
   * Scopes of the token: those of its authorization, or fewer when the client asked for fewer.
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
   * Date of the rotation of a refresh token.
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
   * Neither used, nor revoked, nor expired at this date, and its authorization is not revoked.
   *
   * @param \DateTimeImmutable $now
   *
   * @return bool
   */
  public function isValid(\DateTimeImmutable $now): bool;
}
