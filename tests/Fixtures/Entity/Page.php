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
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Austral\McpBundle\Tests\Fixtures\Repository\PageRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Page of the tests.
 *
 * Translated entity of the module "page" of the test application (as EmailTemplate of email-bundle): a field of
 * its own (name) and the translated fields of PageTranslate (title, content), read and written through the
 * current translation (EntityTranslateMasterTrait of entity-translate-bundle).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 *
 * @implements TranslateMasterInterface<object>
 */
#[ORM\Table(name: 'page')]
#[ORM\Entity(repositoryClass: PageRepository::class)]
class Page extends Entity implements TranslateMasterInterface
{
  /**
   * @use EntityTranslateMasterTrait<object>
   */
  use EntityTranslateMasterTrait;

  /**
   * @var string
   */
  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<object>>
   */
  #[ORM\OneToMany(targetEntity: PageTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  /**
   * @var string
   */
  #[ORM\Column(type: Types::STRING, length: 50)]
  protected string $name = '';

  /**
   * Page constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
    $this->translates = new ArrayCollection();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    $title = $this->__get('title');

    return \is_string($title) && '' !== $title ? $title : $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function getTranslateClassname(): string
  {
    return PageTranslate::class;
  }

  /**
   * {@inheritDoc}
   */
  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $translate = new PageTranslate();
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($this->getLanguageCurrent());
    $this->setTranslateCurrent($translate);

    return $translate;
  }

  /**
   * translate
   * Adds a translation (the first one is the reference one).
   *
   * @param string      $language
   * @param string      $title
   * @param string|null $content
   *
   * @return $this
   */
  public function translate(string $language, string $title, ?string $content = null): self
  {
    $this->setCurrentLanguage($language);
    $translate = $this->createNewTranslateByLanguage();
    \assert($translate instanceof PageTranslate);
    $translate->setTitle($title)->setContent($content);

    return $this;
  }

  /**
   * getName
   *
   * @return string
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * setName
   *
   * @param string|null $name
   *
   * @return $this
   */
  public function setName(?string $name): self
  {
    $this->name = $name ?? '';

    return $this;
  }
}
