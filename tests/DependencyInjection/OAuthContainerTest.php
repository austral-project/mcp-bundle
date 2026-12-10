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

namespace Austral\McpBundle\Tests\DependencyInjection;

use Austral\AdminBundle\Event\AdminEvents;
use Austral\McpBundle\Bridge\Admin\Controller\AccountApplicationController;
use Austral\McpBundle\Bridge\Admin\Controller\OAuthAuthorizeController;
use Austral\McpBundle\Bridge\Admin\Listener\AccountPageListener;
use Austral\McpBundle\Bridge\Admin\OAuthAuthorizationAdmin;
use Austral\McpBundle\Command\OAuthPurgeCommand;
use Austral\McpBundle\Controller\OAuth\MetadataController;
use Austral\McpBundle\Controller\OAuth\RegistrationController;
use Austral\McpBundle\Controller\OAuth\TokenController;
use Austral\McpBundle\DependencyInjection\AustralMcpExtension;
use Austral\McpBundle\EntityManager\McpOAuthAuthorizationEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthClientEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthCodeEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthTokenEntityManager;
use Austral\McpBundle\OAuth\AuthorizationService;
use Austral\McpBundle\OAuth\ClientRegistrar;
use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\OAuth\OAuthPurger;
use Austral\McpBundle\OAuth\OAuthTokenGenerator;
use Austral\McpBundle\OAuth\RedirectUriPolicy;
use Austral\McpBundle\OAuth\TokenService;
use Austral\McpBundle\Security\CompositeAccessTokenHandler;
use Austral\McpBundle\Security\McpAuthenticationEntryPoint;
use Austral\McpBundle\Security\OAuthAccessTokenHandler;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthAuthorization;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthClient;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthCode;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthToken;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use Austral\McpBundle\Tests\Fixtures\Security\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\DependencyInjection\FrameworkExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Austral OAuth Container Test.
 *
 * The services of OAuth (config/oauth.yaml) and of its bridge with the admin are built, explicit, private but the
 * controllers and the aliases for security.yaml; the entity managers of OAuth are lazy; the command is tagged; the
 * interfaces of the entities are resolved; the rate limiter of the registration is defined by the bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthContainerTest extends OAuthTestCase
{
  private const array CONTROLLERS = [MetadataController::class, RegistrationController::class, TokenController::class, AccountApplicationController::class, OAuthAuthorizeController::class];

  /**
   * services
   *
   * @return iterable<string, array{class-string}>
   */
  public static function services(): iterable
  {
    foreach ([
      OAuthEndpoints::class, OAuthTokenGenerator::class, RedirectUriPolicy::class,
      McpOAuthClientEntityManager::class, McpOAuthAuthorizationEntityManager::class, McpOAuthCodeEntityManager::class, McpOAuthTokenEntityManager::class,
      ClientRegistrar::class, AuthorizationService::class, TokenService::class, OAuthPurger::class, OAuthPurgeCommand::class,
      OAuthAccessTokenHandler::class, CompositeAccessTokenHandler::class, McpAuthenticationEntryPoint::class,
      ...self::CONTROLLERS, OAuthAuthorizationAdmin::class,
    ] as $id)
    {
      yield $id => [$id];
    }
  }

  #[DataProvider('services')]
  public function testEachServiceIsBuiltAndExplicit(string $id): void
  {
    $definition = self::extension()->getDefinition($id);

    self::assertFalse($definition->isAutowired(), "The service {$id} is autowired.");
    self::assertFalse($definition->isAutoconfigured(), "The service {$id} is autoconfigured.");
    self::assertSame(\in_array($id, self::CONTROLLERS, true), $definition->isPublic(), "The service {$id} is public or not.");
    self::assertInstanceOf($id, static::getContainer()->get($id));
  }

  public function testTheEntityManagersAreLazy(): void
  {
    $container = self::extension();

    foreach ([McpOAuthClientEntityManager::class, McpOAuthAuthorizationEntityManager::class, McpOAuthCodeEntityManager::class, McpOAuthTokenEntityManager::class] as $id)
    {
      self::assertTrue($container->getDefinition($id)->isLazy(), "{$id} is not lazy.");
    }
  }

  public function testTheAliasesOfSecurityArePublic(): void
  {
    $container = self::extension();

    self::assertTrue($container->getAlias('austral.mcp.token_handler')->isPublic());
    self::assertSame(CompositeAccessTokenHandler::class, (string) $container->getAlias('austral.mcp.token_handler'));
    self::assertTrue($container->getAlias('austral.mcp.authentication_entry_point')->isPublic());
    self::assertSame(McpAuthenticationEntryPoint::class, (string) $container->getAlias('austral.mcp.authentication_entry_point'));
    $kernelContainer = self::$kernel?->getContainer();
    self::assertNotNull($kernelContainer);
    self::assertInstanceOf(CompositeAccessTokenHandler::class, $kernelContainer->get('austral.mcp.token_handler'));
    self::assertInstanceOf(McpAuthenticationEntryPoint::class, $kernelContainer->get('austral.mcp.authentication_entry_point'));
  }

  public function testTheTags(): void
  {
    $container = self::extension();

    self::assertSame([['command' => 'austral:mcp:oauth:purge']], $container->getDefinition(OAuthPurgeCommand::class)->getTag('console.command'));
    self::assertSame([[]], $container->getDefinition(OAuthAuthorizationAdmin::class)->getTag('austral.admin'));
    foreach (self::CONTROLLERS as $controller)
    {
      self::assertSame([[]], $container->getDefinition($controller)->getTag('controller.service_arguments'));
    }
    self::assertSame([['event' => AdminEvents::PAGE_RENDER, 'method' => 'onPageRender']], $container->getDefinition(AccountPageListener::class)->getTag('kernel.event_listener'));
  }

  public function testTheEntitiesAreResolved(): void
  {
    self::assertSame(User::class, $this->doctrine()->getClassMetadata(McpOAuthAuthorization::class)->getAssociationTargetClass('user'));
    self::assertSame(McpOAuthClient::class, $this->doctrine()->getClassMetadata(McpOAuthAuthorization::class)->getAssociationTargetClass('client'));
    self::assertSame(McpOAuthAuthorization::class, $this->doctrine()->getClassMetadata(McpOAuthCode::class)->getAssociationTargetClass('authorization'));
    self::assertSame(McpOAuthAuthorization::class, $this->doctrine()->getClassMetadata(McpOAuthToken::class)->getAssociationTargetClass('authorization'));
    self::assertSame(McpOAuthToken::class, static::getContainer()->getParameter('austral.entity.mcp_oauth_token.class'));
  }

  public function testTheRateLimiterOfTheRegistrationIsDefined(): void
  {
    self::assertInstanceOf(RateLimiterFactoryInterface::class, static::getContainer()->get('limiter.'.AustralMcpExtension::RATE_LIMITER_REGISTRATION));
  }

  public function testThePrependOfTheBundle(): void
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new AustralMcpExtension());
    $container->registerExtension(new FrameworkExtension());
    $container->loadFromExtension('austral_mcp', []);

    new AustralMcpExtension()->prepend($container);

    self::assertSame([['rate_limiter' => [AustralMcpExtension::RATE_LIMITER_REGISTRATION => ['policy' => 'sliding_window', 'limit' => 20, 'interval' => '1 hour']]]], $container->getExtensionConfig('framework'));
  }

  /**
   * extension
   * The services of the bundle as its extension loads them, with admin-bundle.
   *
   * @return ContainerBuilder
   */
  private static function extension(): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', ['AustralAdminBundle' => 'Austral\AdminBundle\AustralAdminBundle']);
    new AustralMcpExtension()->load([], $container);

    return $container;
  }
}
