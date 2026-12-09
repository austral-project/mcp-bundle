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

use Austral\AdminBundle\AustralAdminBundle;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\FilterBundle\AustralFilterBundle;
use Austral\FormBundle\AustralFormBundle;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\ListBundle\AustralListBundle;
use Austral\McpBundle\AustralMcpBundle;
use Austral\McpBundle\Tests\Fixtures\Admin\NewsAdmin;
use Austral\McpBundle\Tests\Fixtures\Admin\PageAdmin;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\Entity\News;
use Austral\McpBundle\Tests\Fixtures\Entity\Page;
use Austral\McpBundle\Tests\Fixtures\Module\PublishAction;
use Austral\McpBundle\Tests\Fixtures\Security\Group;
use Austral\McpBundle\Tests\Fixtures\Security\Role;
use Austral\McpBundle\Tests\Fixtures\Security\User;
use Austral\McpBundle\Tests\Fixtures\Tool\StatsTool;
use Austral\SecurityBundle\AustralSecurityBundle;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\ToolsBundle\AustralToolsBundle;
use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Austral Mcp Kernel of the tests.
 *
 * Application of the tests: the admin with the module "news" (NewsAdmin) and the module "page" of a translated
 * entity (PageAdmin, entity-translate-bundle) on SQLite in memory, security-bundle for the users, the MCP server on /mcp behind a firewall "access_token" (as the recipe adds it to security.yaml) and a
 * tool of the application (StatsTool, tagged by the autoconfiguration). The MCP modules are given to the
 * constructor.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpKernel extends Kernel
{
  use MicroKernelTrait;

  /**
   * MCP modules of the tests: "news" with every action, an excluded field, a description and an extra action,
   * "news-reader" on the same module of the admin, read only.
   *
   * @var array<string, array<string, mixed>>
   */
  public const array MODULES = [
    'news' => [
      'admin_module' => 'news',
      'description' => 'News of the site.',
      'fields' => [
        'exclude' => ['secret'],
        'descriptions' => ['title' => '50 characters max'],
      ],
      'extra_actions' => ['publish' => PublishAction::class],
    ],
    'news-reader' => [
      'admin_module' => 'news',
      'actions' => ['update' => false],
    ],
  ];

  /**
   * MCP module of the translated entity Page, declared by the tests of the translated modules.
   *
   * @var array<string, mixed>
   */
  public const array PAGE_MODULE = ['admin_module' => 'page'];

  /**
   * McpKernel constructor
   *
   * @param string                              $environment
   * @param bool                                $debug
   * @param array<string, array<string, mixed>> $mcpModules  Configuration "austral_mcp.modules"
   */
  public function __construct(string $environment, bool $debug, private readonly array $mcpModules = self::MODULES)
  {
    parent::__construct($environment, $debug);
  }

  /**
   * {@inheritDoc}
   */
  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new SecurityBundle();
    yield new TwigBundle();
    yield new TwigComponentBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralHttpBundle();
    yield new AustralEntityFileBundle();
    yield new AustralEntityTranslateBundle();
    yield new AustralFormBundle();
    yield new AustralListBundle();
    yield new AustralFilterBundle();
    yield new AustralSecurityBundle();
    yield new AustralDesignBundle();
    yield new AustralAdminBundle();
    yield new AustralMcpBundle();
  }

  /**
   * {@inheritDoc}
   */
  public function getProjectDir(): string
  {
    return \dirname(__DIR__, 2);
  }

  /**
   * {@inheritDoc}
   */
  public function getCacheDir(): string
  {
    // One container by configuration of the modules; a new one when the services of the bundle or this kernel
    // change (the container is not checked for freshness outside of the debug mode)
    $files = array_map(static fn (string $file): string => (string) @file_get_contents($file), [
      \dirname(__DIR__, 2).'/config/services.yaml',
      \dirname(__DIR__, 2).'/config/routes.yaml',
      __FILE__,
    ]);

    return sys_get_temp_dir().'/austral-mcp-tests/'.hash('xxh128', serialize([$this->mcpModules, $files])).'/cache';
  }

  /**
   * {@inheritDoc}
   */
  public function getLogDir(): string
  {
    return sys_get_temp_dir().'/austral-mcp-tests/logs';
  }

  /**
   * build
   * symfony/form comes with admin-bundle while symfony/twig-bundle may not: TwigBundle then considers the form
   * unavailable and does not define "twig.extension.form". The pass loads the form services of TwigBundle before
   * its ExtensionPass (priority 10) needs them (as the tests of log-bundle).
   *
   * {@inheritDoc}
   */
  protected function build(ContainerBuilder $container): void
  {
    $container->addCompilerPass(new class implements CompilerPassInterface {
      /**
       * {@inheritDoc}
       */
      public function process(ContainerBuilder $container): void
      {
        if (!$container->has('form.extension') || $container->has('twig.extension.form'))
        {
          return;
        }
        $configDir = \dirname(new \ReflectionClass(TwigBundle::class)->getFileName() ?: '').'/Resources/config';
        new PhpFileLoader($container, new FileLocator($configDir))->load('form.php');
      }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 20);
  }

  /**
   * {@inheritDoc}
   */
  protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'csrf_protection' => true,
        'form' => true,
        'http_client' => true,
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        'default_locale' => 'en',
        'property_access' => true,
        'router' => ['utf8' => true],
        'assets' => true,
      ]);
      $container->loadFromExtension('twig', ['strict_variables' => true]);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true],
        'orm' => self::nativeLazyObjects() + [
          'mappings' => [
            'Mcp' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\McpBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
            'Security' => ['type' => 'attribute', 'dir' => __DIR__.'/Security', 'prefix' => 'Austral\McpBundle\Tests\Fixtures\Security', 'is_bundle' => false],
          ],
        ],
      ]);
      $container->loadFromExtension('austral_security', [
        'entities' => ['user' => User::class, 'role' => Role::class, 'group' => Group::class],
      ]);
      $container->loadFromExtension('austral_mcp', [
        'modules' => $this->mcpModules,
        'entities' => ['access_token' => McpAccessToken::class],
      ]);
      $container->loadFromExtension('security', [
        'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
        'password_hashers' => [UserInterface::class => 'plaintext'],
        'providers' => ['austral_security_user' => ['id' => 'austral.security.user_provider']],
        'firewalls' => [
          // The firewall of the recipe
          'austral_mcp' => [
            'pattern' => '^/mcp',
            'stateless' => true,
            'provider' => 'austral_security_user',
            'user_checker' => 'austral.security.user_checker',
            'access_token' => ['token_handler' => 'austral.mcp.access_token_handler'],
          ],
          'austral_admin' => [
            'pattern' => '^%austral_admin.path%',
            'lazy' => true,
            'provider' => 'austral_security_user',
            'form_login' => ['login_path' => 'austral_admin_security_login', 'check_path' => 'austral_admin_security_login'],
          ],
        ],
        'access_control' => [
          ['path' => '^/mcp', 'roles' => 'IS_AUTHENTICATED_FULLY'],
        ],
      ]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      $container->loadFromExtension('austral_admin', [
        'build' => __DIR__.'/build/entrypoints.json',
        'modules' => [
          'news' => ['name' => 'News', 'class' => NewsAdmin::class, 'entity_manager' => 'austral.mcp.tests.news_entity_manager'],
          'page' => ['name' => 'Page', 'class' => PageAdmin::class, 'entity_manager' => 'austral.mcp.tests.page_entity_manager'],
        ],
      ]);
      $container->register('austral.mcp.tests.news_entity_manager', EntityManager::class)
        ->setArguments([
          '$doctrineEntityManager' => new Reference('doctrine.orm.entity_manager'),
          '$eventDispatcher' => new Reference('event_dispatcher'),
          '$class' => News::class,
        ]);
      $container->register('austral.mcp.tests.page_entity_manager', EntityManager::class)
        ->setArguments([
          '$doctrineEntityManager' => new Reference('doctrine.orm.entity_manager'),
          '$eventDispatcher' => new Reference('event_dispatcher'),
          '$class' => Page::class,
        ]);
      $container->register(NewsAdmin::class, NewsAdmin::class)->addTag('austral.admin');
      $container->register(PageAdmin::class, PageAdmin::class)->addTag('austral.admin');
      // A tool of the application: tagged austral.mcp.tool by the autoconfiguration of the bundle
      $container->register(StatsTool::class, StatsTool::class)->setAutoconfigured(true);

      // The critical errors only on the output of the tests
      $container->register('logger', Logger::class)->setArguments([LogLevel::CRITICAL, 'php://stderr']);
    });
  }

  /**
   * {@inheritDoc}
   */
  protected function configureRoutes(RoutingConfigurator $routes): void
  {
    $routes->import('.', 'austral_admin');
    // As config/routes/austral_mcp.yaml of the recipe
    $routes->import(\dirname(__DIR__, 2).'/config/routes.yaml');
  }

  /**
   * nativeLazyObjects
   * Native lazy objects: an option of DoctrineBundle 2.x, always on (option deprecated) from 3.1.
   *
   * @return array<string, bool>
   */
  private static function nativeLazyObjects(): array
  {
    $version = InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0';

    return version_compare($version, '3.1', '>=') ? [] : ['enable_native_lazy_objects' => true];
  }
}
