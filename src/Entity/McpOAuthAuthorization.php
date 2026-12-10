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
use Austral\McpBundle\Entity\Interfaces\McpOAuthClientInterface;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Mcp OAuth Authorization.
 *
 * Mapped superclass of the OAuth authorization of the application (App\Entity\Austral\McpBundle\McpOAuthAuthorization).
 * The authorization is deleted with its user or its client.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class McpOAuthAuthorization extends Entity implements McpOAuthAuthorizationInterface
{
  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var UserInterface
   */
  #[ORM\ManyToOne(targetEntity: UserInterface::class)]
  #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected UserInterface $user;

  /**
   * @var McpOAuthClientInterface
   */
  #[ORM\ManyToOne(targetEntity: McpOAuthClientInterface::class)]
  #[ORM\JoinColumn(name: 'client_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
  protected McpOAuthClientInterface $client;

  /**
   * @var list<string>
   */
  #[ORM\Column(name: 'scopes', type: Types::JSON)]
  protected array $scopes = [];

  /**
   * @var string
   */
  #[ORM\Column(name: 'resource', type: Types::STRING, length: 2000)]
  protected string $resource = '';

  /**
   * @var \DateTimeImmutable
   */
  #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
  protected \DateTimeImmutable $createdAt;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'last_used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
  protected ?\DateTimeImmutable $lastUsedAt = null;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'revoked_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
  protected ?\DateTimeImmutable $revokedAt = null;

  /**
   * McpOAuthAuthorization constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
    $this->createdAt = new \DateTimeImmutable();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return (string) $this->client;
  }

  /**
   * {@inheritDoc}
   */
  public function getUser(): UserInterface
  {
    return $this->user;
  }

  /**
   * {@inheritDoc}
   */
  public function setUser(UserInterface $user): self
  {
    $this->user = $user;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getClient(): McpOAuthClientInterface
  {
    return $this->client;
  }

  /**
   * {@inheritDoc}
   */
  public function setClient(McpOAuthClientInterface $client): self
  {
    $this->client = $client;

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
  public function getResource(): string
  {
    return $this->resource;
  }

  /**
   * {@inheritDoc}
   */
  public function setResource(string $resource): self
  {
    $this->resource = $resource;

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
  public function getLastUsedAt(): ?\DateTimeImmutable
  {
    return $this->lastUsedAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setLastUsedAt(?\DateTimeImmutable $lastUsedAt): self
  {
    $this->lastUsedAt = $lastUsedAt;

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
  public function isActive(): bool
  {
    return null === $this->revokedAt;
  }
}
