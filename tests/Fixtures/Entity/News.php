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

namespace Austral\McpBundle\Tests\Fixtures\Entity;

use Austral\EntityBundle\Entity\Entity;
use Austral\McpBundle\Tests\Fixtures\Repository\NewsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Austral News of the tests.
 *
 * Entity of the module "news" of the test application: one field of each kind the MCP server exposes, a field
 * excluded by the configuration (secret) and a password field never exposed (accessCode).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\Table(name: 'news')]
#[ORM\Entity(repositoryClass: NewsRepository::class)]
class News extends Entity
{
  /**
   * @var string
   */
  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string
   */
  #[ORM\Column(type: Types::STRING, length: 50)]
  #[Assert\NotBlank]
  #[Assert\Length(max: 50)]
  protected string $title = '';

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
  protected ?string $subtitle = null;

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::TEXT, nullable: true)]
  protected ?string $content = null;

  /**
   * @var bool
   */
  #[ORM\Column(type: Types::BOOLEAN)]
  protected bool $published = false;

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 20, nullable: true)]
  protected ?string $category = null;

  /**
   * @var int|null
   */
  #[ORM\Column(type: Types::INTEGER, nullable: true)]
  protected ?int $views = null;

  /**
   * @var \DateTime|null
   */
  #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
  protected ?\DateTime $publishedAt = null;

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
  protected ?string $accessCode = null;

  /**
   * @var string|null
   */
  #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
  protected ?string $secret = null;

  /**
   * News constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->title;
  }

  /**
   * getTitle
   *
   * @return string
   */
  public function getTitle(): string
  {
    return $this->title;
  }

  /**
   * setTitle
   *
   * @param string|null $title
   *
   * @return self
   */
  public function setTitle(?string $title): self
  {
    $this->title = (string) $title;

    return $this;
  }

  /**
   * getSubtitle
   *
   * @return string|null
   */
  public function getSubtitle(): ?string
  {
    return $this->subtitle;
  }

  /**
   * setSubtitle
   *
   * @param string|null $subtitle
   *
   * @return self
   */
  public function setSubtitle(?string $subtitle): self
  {
    $this->subtitle = $subtitle;

    return $this;
  }

  /**
   * getContent
   *
   * @return string|null
   */
  public function getContent(): ?string
  {
    return $this->content;
  }

  /**
   * setContent
   *
   * @param string|null $content
   *
   * @return self
   */
  public function setContent(?string $content): self
  {
    $this->content = $content;

    return $this;
  }

  /**
   * getPublished
   *
   * @return bool
   */
  public function getPublished(): bool
  {
    return $this->published;
  }

  /**
   * setPublished
   *
   * @param bool $published
   *
   * @return self
   */
  public function setPublished(bool $published): self
  {
    $this->published = $published;

    return $this;
  }

  /**
   * getCategory
   *
   * @return string|null
   */
  public function getCategory(): ?string
  {
    return $this->category;
  }

  /**
   * setCategory
   *
   * @param string|null $category
   *
   * @return self
   */
  public function setCategory(?string $category): self
  {
    $this->category = $category;

    return $this;
  }

  /**
   * getViews
   *
   * @return int|null
   */
  public function getViews(): ?int
  {
    return $this->views;
  }

  /**
   * setViews
   *
   * @param int|null $views
   *
   * @return self
   */
  public function setViews(?int $views): self
  {
    $this->views = $views;

    return $this;
  }

  /**
   * getPublishedAt
   *
   * @return \DateTime|null
   */
  public function getPublishedAt(): ?\DateTime
  {
    return $this->publishedAt;
  }

  /**
   * setPublishedAt
   *
   * @param \DateTime|null $publishedAt
   *
   * @return self
   */
  public function setPublishedAt(?\DateTime $publishedAt): self
  {
    $this->publishedAt = $publishedAt;

    return $this;
  }

  /**
   * getAccessCode
   *
   * @return string|null
   */
  public function getAccessCode(): ?string
  {
    return $this->accessCode;
  }

  /**
   * setAccessCode
   *
   * @param string|null $accessCode
   *
   * @return self
   */
  public function setAccessCode(?string $accessCode): self
  {
    $this->accessCode = $accessCode;

    return $this;
  }

  /**
   * getSecret
   *
   * @return string|null
   */
  public function getSecret(): ?string
  {
    return $this->secret;
  }

  /**
   * setSecret
   *
   * @param string|null $secret
   *
   * @return self
   */
  public function setSecret(?string $secret): self
  {
    $this->secret = $secret;

    return $this;
  }
}
