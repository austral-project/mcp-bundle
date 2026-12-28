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
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthAuthorization;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthClient;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthCode;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthToken;
use Austral\McpBundle\Tests\Fixtures\Entity\News;
use Austral\McpBundle\Tests\Fixtures\Entity\Page;
use Austral\McpBundle\Tests\Fixtures\Module\NewsObjectRight;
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
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Austral Mcp Kernel of the tests.
 *
 * Application of the tests: the admin with the module "news" (NewsAdmin) and the module "page" of a translated
 * entity (PageAdmin, entity-translate-bundle) on SQLite in memory, security-bundle for the users (and "my account"),
 * the MCP server on /mcp behind a firewall "access_token" (as the recipe adds it to security.yaml, with
 * %austral_mcp.path%: personal and OAuth tokens, entry point and failure handler of the bundle, the endpoints of OAuth
 * without firewall), the MCP tokens in the admin (Bridge/Admin) and a tool of the application (StatsTool, tagged by
 * the autoconfiguration). The MCP modules, OAuth (austral_mcp.oauth.enabled), the path of the MCP server
 * (austral_mcp.path, not configured by default) and other options of austral_mcp and austral_admin (the hosts:
 * austral_mcp.host, austral_admin.host and austral_admin.path) are given to the constructor; the firewalls and the
 * access rules have the hosts of the recipes (host: '%austral_mcp.host%', '%austral_admin.host%': "" for every
 * host). framework.trusted_hosts is configured (TRUSTED_HOSTS), as the recipe requires it for OAuth.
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
   * framework.trusted_hosts of the tests: the hosts of the requests of the tests.
   *
   * @var list<string>
   */
  public const array TRUSTED_HOSTS = ['^localhost$', '^127\\.0\\.0\\.1$', '^((www|mcp|admin)\\.)?example\\.com$'];

  /**
   * Registrations of OAuth clients by client IP, in a test.
   */
  public const int REGISTRATION_LIMIT = 5;

  /**
   * McpKernel constructor
   *
   * @param string                              $environment
   * @param bool                                $debug
   * @param array<string, array<string, mixed>> $mcpModules  Configuration "austral_mcp.modules"
   * @param bool                                $oauth       Configuration "austral_mcp.oauth.enabled"
   * @param string|null                         $mcpPath     Configuration "austral_mcp.path", not configured when null
   * @param array<string, mixed>                $mcpConfig   Other options of "austral_mcp" (host)
   * @param array<string, mixed>                $adminConfig Other options of "austral_admin" (host, path)
   * @param list<class-string>                  $providers   Providers of module actions of the application
   *                                                         (McpModuleActionProviderInterface, autoconfigured)
   */
  public function __construct(
    string $environment,
    bool $debug,
    private readonly array $mcpModules = self::MODULES,
    private readonly bool $oauth = false,
    private readonly ?string $mcpPath = null,
    private readonly array $mcpConfig = [],
    private readonly array $adminConfig = [],
    private readonly array $providers = [],
  ) {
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
    // (the bridge with the admin, the module of the tokens, the templates and the translations included)
    $root = \dirname(__DIR__, 2);
    $files = array_map(static fn (string $file): string => (string) @file_get_contents($file), [
      $root.'/config/services.yaml',
      $root.'/config/oauth.yaml',
      $root.'/config/routes.yaml',
      $root.'/config/bridge/admin.yaml',
      $root.'/src/Bridge/Admin/austral_admin.yaml',
      ...(glob($root.'/templates/admin/*.twig') ?: []),
      ...(glob($root.'/translations/*.yaml') ?: []),
      __FILE__,
    ]);

    return sys_get_temp_dir().'/austral-mcp-tests/'.hash('xxh128', serialize([$this->mcpModules, $this->oauth, $this->mcpPath, $this->mcpConfig, $this->adminConfig, $this->providers, $files])).'/cache';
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
        'trusted_hosts' => self::TRUSTED_HOSTS,
        // The registrations of OAuth clients: limited as the application can do it, in memory (one test, one count)
        'rate_limiter' => [
          'austral_mcp_oauth_registration' => ['policy' => 'fixed_window', 'limit' => self::REGISTRATION_LIMIT, 'interval' => '1 hour', 'storage_service' => 'austral.mcp.tests.rate_limiter_storage'],
        ],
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
      $container->loadFromExtension('austral_mcp', (null !== $this->mcpPath ? ['path' => $this->mcpPath] : []) + $this->mcpConfig + [
        'modules' => $this->mcpModules,
        'oauth' => ['enabled' => $this->oauth],
        'entities' => [
          'access_token' => McpAccessToken::class,
          'oauth_client' => McpOAuthClient::class,
          'oauth_authorization' => McpOAuthAuthorization::class,
          'oauth_code' => McpOAuthCode::class,
          'oauth_token' => McpOAuthToken::class,
        ],
      ]);
      $container->loadFromExtension('security', [
        'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
        'password_hashers' => [UserInterface::class => 'plaintext'],
        'providers' => ['austral_security_user' => ['id' => 'austral.security.user_provider']],
        'firewalls' => [
          // The firewalls of the recipe
          'austral_mcp_oauth' => [
            'pattern' => '^(%austral_mcp.path%/oauth/|/\.well-known/oauth-)',
            'host' => '%austral_mcp.host%',
            'security' => false,
          ],
          'austral_mcp' => [
            'pattern' => '^%austral_mcp.path%$',
            'host' => '%austral_mcp.host%',
            'stateless' => true,
            'provider' => 'austral_security_user',
            'user_checker' => 'austral.security.user_checker',
            'entry_point' => 'austral.mcp.authentication_entry_point',
            'access_token' => [
              'token_handler' => 'austral.mcp.token_handler',
              'failure_handler' => 'austral.mcp.authentication_entry_point',
            ],
          ],
          'austral_admin' => [
            'pattern' => '^%austral_admin.path%',
            'host' => '%austral_admin.host%',
            'lazy' => true,
            'provider' => 'austral_security_user',
            'form_login' => ['login_path' => 'austral_admin_security_login', 'check_path' => 'austral_admin_security_login'],
          ],
        ],
        'access_control' => [
          ['path' => '^%austral_mcp.path%$', 'host' => '%austral_mcp.host%', 'roles' => 'IS_AUTHENTICATED_FULLY'],
          // As security.yaml of security-bundle
          ['path' => '^%austral_admin.path%/(login|logout|password)', 'host' => '%austral_admin.host%', 'roles' => 'PUBLIC_ACCESS'],
          ['path' => '^%austral_admin.path%', 'host' => '%austral_admin.host%', 'roles' => 'ROLE_ADMIN_ACCESS'],
        ],
      ]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      $container->loadFromExtension('austral_admin', $this->adminConfig + [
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
      // The rule of the rights by object, used by the modules with "objectRights" only (ObjectRightsTest)
      $container->register(NewsObjectRight::class, NewsObjectRight::class)->addTag('austral.admin.object_right');
      // A tool of the application: tagged austral.mcp.tool by the autoconfiguration of the bundle
      $container->register(StatsTool::class, StatsTool::class)->setAutoconfigured(true);
      // The providers of module actions of the test: tagged austral.mcp.module_action_provider by the
      // autoconfiguration of the bundle
      foreach ($this->providers as $provider)
      {
        $container->register($provider, $provider)->setAutowired(true)->setAutoconfigured(true);
      }

      $container->register('austral.mcp.tests.rate_limiter_storage', InMemoryStorage::class);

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
