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
use Austral\McpBundle\Entity\Interfaces\McpOAuthClientInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Mcp OAuth Client.
 *
 * Mapped superclass of the OAuth client of the application (App\Entity\Austral\McpBundle\McpOAuthClient).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class McpOAuthClient extends Entity implements McpOAuthClientInterface
{
  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string
   */
  #[ORM\Column(name: 'client_id', type: Types::STRING, length: 64, unique: true)]
  protected string $clientId = '';

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'client_name', type: Types::STRING, length: 100, nullable: true)]
  protected ?string $clientName = null;

  /**
   * @var list<string>
   */
  #[ORM\Column(name: 'redirect_uris', type: Types::JSON)]
  protected array $redirectUris = [];

  /**
   * @var list<string>
   */
  #[ORM\Column(name: 'grant_types', type: Types::JSON)]
  protected array $grantTypes = [];

  /**
   * @var string
   */
  #[ORM\Column(name: 'source', type: Types::STRING, length: 10)]
  protected string $source = self::SOURCE_DCR;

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
   * McpOAuthClient constructor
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
    return $this->clientName ?? $this->clientId;
  }

  /**
   * {@inheritDoc}
   */
  public function getClientId(): string
  {
    return $this->clientId;
  }

  /**
   * {@inheritDoc}
   */
  public function setClientId(string $clientId): self
  {
    $this->clientId = $clientId;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getClientName(): ?string
  {
    return $this->clientName;
  }

  /**
   * {@inheritDoc}
   */
  public function setClientName(?string $clientName): self
  {
    $this->clientName = $clientName;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRedirectUris(): array
  {
    return $this->redirectUris;
  }

  /**
   * {@inheritDoc}
   */
  public function setRedirectUris(array $redirectUris): self
  {
    $this->redirectUris = $redirectUris;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getGrantTypes(): array
  {
    return $this->grantTypes;
  }

  /**
   * {@inheritDoc}
   */
  public function setGrantTypes(array $grantTypes): self
  {
    $this->grantTypes = $grantTypes;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function hasGrantType(string $grantType): bool
  {
    return \in_array($grantType, $this->grantTypes, true);
  }

  /**
   * {@inheritDoc}
   */
  public function getSource(): string
  {
    return $this->source;
  }

  /**
   * {@inheritDoc}
   */
  public function setSource(string $source): self
  {
    $this->source = $source;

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
}
