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

namespace Austral\McpBundle\Entity;

use Austral\EntityBundle\Entity\Entity;
use Austral\McpBundle\Entity\Interfaces\McpOAuthAuthorizationInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthTokenInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Mcp OAuth Token.
 *
 * Mapped superclass of the OAuth token of the application (App\Entity\Austral\McpBundle\McpOAuthToken), access or
 * refresh. The token is deleted with its authorization.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class McpOAuthToken extends Entity implements McpOAuthTokenInterface
{
  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var McpOAuthAuthorizationInterface
   */
  #[ORM\ManyToOne(targetEntity: McpOAuthAuthorizationInterface::class)]
  #[ORM\JoinColumn(name: 'authorization_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected McpOAuthAuthorizationInterface $authorization;

  /**
   * @var string
   */
  #[ORM\Column(name: 'type', type: Types::STRING, length: 10)]
  protected string $type = self::TYPE_ACCESS;

  /**
   * @var string
   */
  #[ORM\Column(name: 'token_hash', type: Types::STRING, length: 64, unique: true)]
  protected string $tokenHash = '';

  /**
   * @var string
   */
  #[ORM\Column(name: 'token_prefix', type: Types::STRING, length: 16)]
  protected string $tokenPrefix = '';

  /**
   * @var list<string>
   */
  #[ORM\Column(name: 'scopes', type: Types::JSON)]
  protected array $scopes = [];

  /**
   * @var \DateTimeImmutable
   */
  #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
  protected \DateTimeImmutable $createdAt;

  /**
   * @var \DateTimeImmutable
   */
  #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
  protected \DateTimeImmutable $expiresAt;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
  protected ?\DateTimeImmutable $usedAt = null;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'revoked_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
  protected ?\DateTimeImmutable $revokedAt = null;

  /**
   * McpOAuthToken constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
    $this->createdAt = new \DateTimeImmutable();
    $this->expiresAt = $this->createdAt;
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return "{$this->tokenPrefix}…";
  }

  /**
   * {@inheritDoc}
   */
  public function getAuthorization(): McpOAuthAuthorizationInterface
  {
    return $this->authorization;
  }

  /**
   * {@inheritDoc}
   */
  public function setAuthorization(McpOAuthAuthorizationInterface $authorization): self
  {
    $this->authorization = $authorization;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getType(): string
  {
    return $this->type;
  }

  /**
   * {@inheritDoc}
   */
  public function setType(string $type): self
  {
    $this->type = $type;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTokenHash(): string
  {
    return $this->tokenHash;
  }

  /**
   * {@inheritDoc}
   */
  public function setTokenHash(string $tokenHash): self
  {
    $this->tokenHash = $tokenHash;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTokenPrefix(): string
  {
    return $this->tokenPrefix;
  }

  /**
   * {@inheritDoc}
   */
  public function setTokenPrefix(string $tokenPrefix): self
  {
    $this->tokenPrefix = $tokenPrefix;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getScopes(): array
  {
    return $this->scopes;
  }

  /**
   * {@inheritDoc}
   */
  public function setScopes(array $scopes): self
  {
    $this->scopes = $scopes;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getCreatedAt(): \DateTimeImmutable
  {
    return $this->createdAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setCreatedAt(\DateTimeImmutable $createdAt): self
  {
    $this->createdAt = $createdAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getExpiresAt(): \DateTimeImmutable
  {
    return $this->expiresAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setExpiresAt(\DateTimeImmutable $expiresAt): self
  {
    $this->expiresAt = $expiresAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getUsedAt(): ?\DateTimeImmutable
  {
    return $this->usedAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setUsedAt(?\DateTimeImmutable $usedAt): self
  {
    $this->usedAt = $usedAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRevokedAt(): ?\DateTimeImmutable
  {
    return $this->revokedAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setRevokedAt(?\DateTimeImmutable $revokedAt): self
  {
    $this->revokedAt = $revokedAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function isValid(\DateTimeImmutable $now): bool
  {
    return null === $this->usedAt && null === $this->revokedAt && $this->expiresAt > $now && $this->authorization->isActive();
  }
}
