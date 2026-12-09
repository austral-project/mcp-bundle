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

namespace Austral\McpBundle\Tests\Fixtures;

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleRoles;
use Austral\McpBundle\Security\AccessTokenGenerator;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\Entity\News;
use Austral\McpBundle\Tests\Fixtures\Security\Group;
use Austral\McpBundle\Tests\Fixtures\Security\Role;
use Austral\McpBundle\Tests\Fixtures\Security\User;
use Austral\McpBundle\Tool\RegisteredTool;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\ErrorHandler\ErrorHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Austral Mcp Test Case.
 *
 * The test application on an empty database in memory, with three users: "root", "editor" (an admin user whose
 * group gives the rights of editorActions() on the module "news") and "visitor" (an admin user without any right
 * on the modules). login() makes a user the user of a request of the MCP server, without HTTP.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class McpTestCase extends WebTestCase
{
  /**
   * @var KernelBrowser
   */
  protected KernelBrowser $client;

  /**
   * createKernel
   *
   * @param array<string, mixed> $options
   *
   * @return KernelInterface
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new McpKernel('test', false, static::mcpModules());
  }

  /**
   * mcpModules
   * Configuration "austral_mcp.modules" of the test.
   *
   * @return array<string, array<string, mixed>>
   */
  protected static function mcpModules(): array
  {
    return McpKernel::MODULES;
  }

  /**
   * editorActions
   * Actions of the module "news" granted to "editor".
   *
   * @return list<string>
   */
  protected static function editorActions(): array
  {
    return [ModuleAction::LIST];
  }

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->client = static::createClient();
    $this->client->disableReboot();
    $doctrine = $this->doctrine();
    $schemaTool = new SchemaTool($doctrine);
    $schemaTool->createSchema($doctrine->getMetadataFactory()->getAllMetadata());

    $this->user('root', UserInterface::USER_TYPE_ROOT);
    $this->user('visitor', UserInterface::USER_TYPE_ADMIN);
    $editor = $this->user('editor', UserInterface::USER_TYPE_ADMIN);
    $group = new Group();
    $group->setName('Editors')->setKeyname('editors');
    $registry = $this->service(ModuleRegistry::class);
    foreach (static::editorActions() as $action)
    {
      $name = ModuleRoles::role($registry->get('news'), $action);
      $role = new Role();
      $role->setRole($name)->setName($name);
      $doctrine->persist($role);
      $group->addRole($role);
    }
    $doctrine->persist($group);
    $editor->addGroup($group);
    $doctrine->flush();
  }

  /**
   * tearDown
   * FrameworkBundle::boot() registers the ErrorHandler of Symfony as exception handler: it is removed after the
   * test, PHPUnit fails a test that leaves a handler (risky).
   *
   * @return void
   */
  protected function tearDown(): void
  {
    parent::tearDown();
    while (true)
    {
      $handler = set_exception_handler(static fn (\Throwable $exception) => null);
      restore_exception_handler();
      if (!\is_array($handler) || !$handler[0] instanceof ErrorHandler)
      {
        return;
      }
      restore_exception_handler();
    }
  }

  /**
   * service
   *
   * @template T of object
   *
   * @param class-string<T> $id
   *
   * @return T
   */
  protected function service(string $id): object
  {
    $service = static::getContainer()->get($id);
    self::assertInstanceOf($id, $service);

    return $service;
  }

  /**
   * doctrine
   *
   * @return EntityManagerInterface
   */
  protected function doctrine(): EntityManagerInterface
  {
    return $this->service(EntityManagerInterface::class);
  }

  /**
   * user
   *
   * @param string $username
   * @param string $type
   *
   * @return User
   */
  protected function user(string $username, string $type): User
  {
    $user = new User();
    $user->setUsername($username)->setEmail("{$username}@austral.dev")->setIsActive(true)->setTypeUser($type)->setLanguage('en');
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();

    return $user;
  }

  /**
   * findUser
   *
   * @param string $username
   *
   * @return User
   */
  protected function findUser(string $username): User
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);

    return $user;
  }

  /**
   * news
   *
   * @param array<string, mixed> $values Values of the properties, by setter name without "set"
   *
   * @return News
   */
  protected function news(array $values = []): News
  {
    $news = new News();
    foreach ($values + ['title' => 'Hello', 'content' => '<p>Hello world</p>', 'secret' => 's3cret'] as $property => $value)
    {
      $news->{'set'.ucfirst($property)}($value);
    }
    $this->doctrine()->persist($news);
    $this->doctrine()->flush();

    return $news;
  }

  /**
   * reload
   * The news as saved in the database.
   *
   * @param News $news
   *
   * @return News
   */
  protected function reload(News $news): News
  {
    $id = $news->getId();
    $this->doctrine()->clear();
    $fresh = $this->doctrine()->find(News::class, $id);
    self::assertInstanceOf(News::class, $fresh);

    return $fresh;
  }

  /**
   * login
   * The user becomes the user of a request of the MCP server (the tools of the modules need the request).
   *
   * @param string $username
   *
   * @return void
   */
  protected function login(string $username): void
  {
    $user = $this->findUser($username);
    $this->service(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($user, 'austral_mcp', $user->getRoles()));
    $requestStack = $this->service(RequestStack::class);
    while (null !== $requestStack->pop())
    {
      continue;
    }
    $requestStack->push(Request::create('https://example.com/mcp', 'POST'));
    // The tools are built for the user of the request
    $this->service(ToolRegistry::class)->reset();
  }

  /**
   * tool
   * A tool granted to the user logged in.
   *
   * @param string $name
   *
   * @return RegisteredTool
   */
  protected function tool(string $name): RegisteredTool
  {
    $tool = $this->service(ToolRegistry::class)->get($name);
    self::assertNotNull($tool, "The tool {$name} is not granted.");

    return $tool;
  }

  /**
   * accessToken
   * A personal access token of the user, saved as the command austral:mcp:token:create saves it.
   *
   * @param string      $username
   * @param string      $expiresAt Date of expiration
   * @param string|null $revokedAt Date of revocation
   * @param string      $name
   *
   * @return array{string, McpAccessToken} The token and its entity
   */
  protected function accessToken(string $username, string $expiresAt = '+30 days', ?string $revokedAt = null, string $name = 'Claude'): array
  {
    $generator = new AccessTokenGenerator();
    $token = $generator->generate();
    $entity = new McpAccessToken();
    $entity->setUser($this->findUser($username))
      ->setName($name)
      ->setTokenHash($generator->hash($token))
      ->setTokenPrefix($generator->displayPrefix($token))
      ->setExpiresAt(new \DateTimeImmutable($expiresAt))
      ->setRevokedAt(null !== $revokedAt ? new \DateTimeImmutable($revokedAt) : null);
    $this->doctrine()->persist($entity);
    $this->doctrine()->flush();

    return [$token, $entity];
  }
}
