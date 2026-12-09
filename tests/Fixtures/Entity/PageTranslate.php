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

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Austral Page Translate of the tests.
 *
 * A translation of a Page (as EmailTemplateTranslate of email-bundle): its language and its translated fields.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 *
 * @implements TranslateChildInterface<object>
 */
#[ORM\Table(name: 'page_translate')]
#[ORM\Entity]
class PageTranslate extends Entity implements TranslateChildInterface
{
  /**
   * @use EntityTranslateChildTrait<object>
   */
  use EntityTranslateChildTrait;

  /**
   * @var string
   */
  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<object>
   */
  #[ORM\ManyToOne(targetEntity: Page::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', nullable: false)]
  protected TranslateMasterInterface $master;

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
  #[ORM\Column(type: Types::TEXT, nullable: true)]
  protected ?string $content = null;

  /**
   * PageTranslate constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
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
   * @return $this
   */
  public function setTitle(?string $title): self
  {
    $this->title = $title ?? '';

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
   * @return $this
   */
  public function setContent(?string $content): self
  {
    $this->content = $content;

    return $this;
  }
}
