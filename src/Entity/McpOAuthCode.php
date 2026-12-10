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
use Austral\McpBundle\Entity\Interfaces\McpOAuthCodeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Mcp OAuth Code.
 *
 * Mapped superclass of the authorization code of the application (App\Entity\Austral\McpBundle\McpOAuthCode). The
 * code is deleted with its authorization.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class McpOAuthCode extends Entity implements McpOAuthCodeInterface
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
  #[ORM\Column(name: 'code_hash', type: Types::STRING, length: 64, unique: true)]
  protected string $codeHash = '';

  /**
   * @var string
   */
  #[ORM\Column(name: 'redirect_uri', type: Types::STRING, length: 2000)]
  protected string $redirectUri = '';

  /**
   * @var string
   */
  #[ORM\Column(name: 'code_challenge', type: Types::STRING, length: 128)]
  protected string $codeChallenge = '';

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
   * McpOAuthCode constructor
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
    return $this->id;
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
  public function getCodeHash(): string
  {
    return $this->codeHash;
  }

  /**
   * {@inheritDoc}
   */
  public function setCodeHash(string $codeHash): self
  {
    $this->codeHash = $codeHash;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRedirectUri(): string
  {
    return $this->redirectUri;
  }

  /**
   * {@inheritDoc}
   */
  public function setRedirectUri(string $redirectUri): self
  {
    $this->redirectUri = $redirectUri;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getCodeChallenge(): string
  {
    return $this->codeChallenge;
  }

  /**
   * {@inheritDoc}
   */
  public function setCodeChallenge(string $codeChallenge): self
  {
    $this->codeChallenge = $codeChallenge;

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
}
