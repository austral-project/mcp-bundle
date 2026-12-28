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

namespace Austral\McpBundle\Tests\Module\Action;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Module\ModuleEntities;
use Austral\McpBundle\Tests\Fixtures\Admin\NewsAdmin;
use Austral\McpBundle\Tests\Fixtures\Entity\News;
use Austral\McpBundle\Tests\Fixtures\McpKernel;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Austral Object Rights Test.
 *
 * The rights by object of the module of the admin (Fixtures/Module/NewsObjectRight) in the tools: "editor" lists and edits
 * the news, not those of somebody else ("Other") and he only sees "Locked"; root sees and edits everything.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ObjectRightsTest extends McpTestCase
{
  /**
   * {@inheritDoc}
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new McpKernel('test', false, static::mcpModules(), adminConfig: ['modules' => [
      'news' => ['name' => 'News', 'class' => NewsAdmin::class, 'entity_manager' => 'austral.mcp.tests.news_entity_manager', 'objectRights' => true],
    ]]);
  }

  /**
   * {@inheritDoc}
   */
  protected static function editorActions(): array
  {
    return [ModuleAction::LIST, ModuleAction::EDIT];
  }

  /**
   * testTheList
   *
   * @return void
   */
  public function testTheList(): void
  {
    foreach (['Mine', 'Other', 'Locked'] as $title)
    {
      $this->news(['title' => $title]);
    }

    $this->login('editor');
    $list = $this->tool('news_list')->execute([]);
    self::assertIsArray($list);
    self::assertSame(2, $list['total']);
    self::assertEqualsCanonicalizing(['Mine', 'Locked'], array_column($list['items'], 'label'));
    $list = $this->tool('news_list')->execute(['search' => 'Other']);
    self::assertIsArray($list);
    self::assertSame([], $list['items'], 'The search does not find it either.');

    $this->login('root');
    $list = $this->tool('news_list')->execute([]);
    self::assertIsArray($list);
    self::assertSame(3, $list['total']);
  }

  /**
   * testTheNewsOfTheUser
   *
   * @return void
   */
  public function testTheNewsOfTheUser(): void
  {
    $news = $this->news(['title' => 'Mine']);
    $this->login('editor');

    $result = $this->tool('news_get')->execute(['id' => $news->getId()]);
    self::assertIsArray($result);
    self::assertSame('Mine', $result['label']);
    $this->tool('news_update')->execute(['id' => $news->getId(), 'fields' => ['views' => 12]]);
    self::assertSame(12, $this->reload($news)->getViews());
  }

  /**
   * @return iterable<string, array{string, string}>
   */
  public static function refused(): iterable
  {
    foreach (['Other', 'Locked'] as $title)
    {
      foreach (['news_get', 'news_update'] as $tool)
      {
        yield "{$title}, {$tool}" => [$title, $tool];
      }
    }
  }

  /**
   * testARefusedNewsIsNotFound
   * The same error as for an unknown id.
   *
   * @param string $title
   * @param string $tool
   *
   * @return void
   */
  #[DataProvider('refused')]
  public function testARefusedNewsIsNotFound(string $title, string $tool): void
  {
    $news = $this->news(['title' => $title, 'views' => 3]);
    $arguments = ['id' => $news->getId()] + ('news_update' === $tool ? ['fields' => ['views' => 12]] : []);
    $this->login('editor');

    try
    {
      $this->tool($tool)->execute($arguments);
      self::fail('The news is refused by the rights by object.');
    }
    catch (McpToolException $exception)
    {
      self::assertSame('mcp.errors.not_found', $exception->getMessageKey());
      self::assertSame(['%id%' => $news->getId()], $exception->getParameters());
    }
    self::assertSame(3, $this->reload($news)->getViews());

    $this->login('root');
    self::assertIsArray($this->tool($tool)->execute($arguments));
  }

  /**
   * testTheVariantsWithTheModuleKeepTheRightsByObject
   * findInModule() and formInModule(), for the extra actions: the same rights by object.
   *
   * @return void
   */
  public function testTheVariantsWithTheModuleKeepTheRightsByObject(): void
  {
    $mine = $this->news(['title' => 'Mine']);
    $locked = $this->news(['title' => 'Locked']);
    $other = $this->news(['title' => 'Other']);
    $this->login('editor');
    $entities = $this->service(ModuleEntities::class);
    $module = $this->service(ModuleFactory::class)->create('news');
    $request = $this->service(RequestStack::class)->getCurrentRequest();
    self::assertNotNull($request);

    $found = $entities->findInModule($module, $request, (string) $mine->getId(), ModuleAction::EDIT);
    self::assertInstanceOf(News::class, $found);
    self::assertSame('Mine', $entities->formInModule($module, $request, $found)->get('title')->getData());
    self::assertInstanceOf(News::class, $entities->findInModule($module, $request, (string) $locked->getId()), 'Listed, not changed.');
    foreach ([[$locked, ModuleAction::EDIT], [$other, ModuleAction::LIST]] as [$news, $action])
    {
      try
      {
        $entities->findInModule($module, $request, (string) $news->getId(), $action);
        self::fail('The news is refused by the rights by object.');
      }
      catch (McpToolException $exception)
      {
        self::assertSame('mcp.errors.not_found', $exception->getMessageKey());
      }
    }
  }

  /**
   * testAnExtraActionSavesInTheModule
   * saveInModule(), for the extra actions: the form of formInModule() saved as the admin saves it.
   *
   * @return void
   */
  public function testAnExtraActionSavesInTheModule(): void
  {
    $mine = $this->news(['title' => 'Mine']);
    $this->login('editor');
    $entities = $this->service(ModuleEntities::class);
    $module = $this->service(ModuleFactory::class)->create('news');
    $request = $this->service(RequestStack::class)->getCurrentRequest();
    self::assertNotNull($request);

    $found = $entities->findInModule($module, $request, (string) $mine->getId(), ModuleAction::EDIT);
    self::assertInstanceOf(News::class, $found);
    $form = $entities->formInModule($module, $request, $found);
    $form->submit(['title' => 'Saved'], false);
    self::assertTrue($form->isValid());
    $entities->saveInModule($module, $request, $form, $found);

    self::assertSame('Saved', $this->reload($mine)->getTitle());
  }
}
