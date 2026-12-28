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

namespace Austral\McpBundle\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;
use Austral\McpBundle\Entity\Interfaces\McpAccessTokenInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthAuthorizationInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthClientInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthCodeInterface;
use Austral\McpBundle\Entity\Interfaces\McpOAuthTokenInterface;
use Austral\McpBundle\Module\Action\McpModuleActionProviderInterface;
use Austral\McpBundle\Tool\McpToolInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Austral Mcp Extension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralMcpExtension extends Extension implements PrependExtensionInterface
{
  /**
   * Parameter of the modules of the configuration, read and removed by McpModulePass.
   */
  public const string PARAMETER_MODULES = 'austral_mcp.modules';

  /**
   * Parameter of the path of the MCP server (austral_mcp.path), used by the routes of the bundle and by the firewalls
   * of security.yaml (pattern: ^%austral_mcp.path%$).
   */
  public const string PARAMETER_PATH = 'austral_mcp.path';

  /**
   * Parameter of the host of the MCP server (austral_mcp.host), "" when the server answers on every host: used by the
   * routes of the bundle and by the firewalls of security.yaml (host: '%austral_mcp.host%', "" for every host).
   */
  public const string PARAMETER_HOST = 'austral_mcp.host';

  /**
   * Tag of the tools that are not based on a module (McpToolInterface).
   */
  public const string TAG_TOOL = 'austral.mcp.tool';

  /**
   * Tag of the providers of actions of the MCP modules (McpModuleActionProviderInterface).
   */
  public const string TAG_MODULE_ACTION_PROVIDER = 'austral.mcp.module_action_provider';

  /**
   * Rate limiter of the registration of the OAuth clients (framework.rate_limiter), by client IP.
   */
  public const string RATE_LIMITER_REGISTRATION = 'austral_mcp_oauth_registration';

  /**
   * Registrations of OAuth clients by client IP and by hour, by default.
   */
  public const int REGISTRATION_LIMIT = 20;

  /**
   * {@inheritDoc}
   */
  public function prepend(ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $container->getParameterBag()->resolveValue($container->getExtensionConfig($this->getAlias())));
    // Set before the other extensions are loaded: security.yaml uses them (pattern: ^%austral_mcp.path%$, host:
    // '%austral_mcp.host%').
    $container->setParameter(self::PARAMETER_PATH, $config['path']);
    $container->setParameter(self::PARAMETER_HOST, $config['host'] ?? '');
    // The modules of the tokens and of the OAuth authorizations in the admin (Bridge/Admin), added before the
    // configuration of the application, which can change or disable them; the module of the authorizations is
    // disabled with OAuth.
    if (class_exists(AdminModulesPrepender::class) && AdminModulesPrepender::prepend($container, \dirname(__DIR__).'/Bridge/Admin/austral_admin.yaml') && !$config['oauth']['enabled'])
    {
      $container->prependExtensionConfig('austral_admin', ['modules' => ['mcp' => ['children' => ['applications' => ['enabled' => false]]]]]);
    }
    // The interfaces of the associations are resolved before the configuration of the application.
    if ($container->hasExtension('doctrine'))
    {
      $container->prependExtensionConfig('doctrine', [
        'orm' => [
          'resolve_target_entities' => [
            McpAccessTokenInterface::class => $config['entities']['access_token'],
            McpOAuthClientInterface::class => $config['entities']['oauth_client'],
            McpOAuthAuthorizationInterface::class => $config['entities']['oauth_authorization'],
            McpOAuthCodeInterface::class => $config['entities']['oauth_code'],
            McpOAuthTokenInterface::class => $config['entities']['oauth_token'],
          ],
        ],
      ]);
    }
    // The rate limiter of the registration of the OAuth clients, that the application can change in its
    // configuration (framework.rate_limiter.austral_mcp_oauth_registration).
    if ($container->hasExtension('framework'))
    {
      $container->prependExtensionConfig('framework', [
        'rate_limiter' => [
          self::RATE_LIMITER_REGISTRATION => ['policy' => 'sliding_window', 'limit' => self::REGISTRATION_LIMIT, 'interval' => '1 hour'],
        ],
      ]);
    }
  }

  /**
   * load
   *
   * @param array<array-key, mixed> $configs
   * @param ContainerBuilder        $container
   *
   * @return void
   *
   * @throws InvalidConfigurationException when the path of the MCP server overlaps the path of the admin on the same host
   * @throws \InvalidArgumentException     when the admin has its own host, OAuth is enabled and the MCP server has no host
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $this->checkPath(
      $config['path'],
      $config['host'],
      $container->hasParameter('austral_admin.path') ? $container->getParameter('austral_admin.path') : null,
      $container->hasParameter('austral_admin.host') ? $container->getParameter('austral_admin.host') : null,
    );
    $this->checkHost($config['host'], $container->hasParameter('austral_admin.host') ? $container->getParameter('austral_admin.host') : null, $config['oauth']['enabled']);
    $container->setParameter(self::PARAMETER_PATH, $config['path']);
    $container->setParameter(self::PARAMETER_HOST, $config['host'] ?? '');
    $container->setParameter('austral.entity.mcp_access_token.class', $config['entities']['access_token']);
    $container->setParameter('austral.entity.mcp_oauth_client.class', $config['entities']['oauth_client']);
    $container->setParameter('austral.entity.mcp_oauth_authorization.class', $config['entities']['oauth_authorization']);
    $container->setParameter('austral.entity.mcp_oauth_code.class', $config['entities']['oauth_code']);
    $container->setParameter('austral.entity.mcp_oauth_token.class', $config['entities']['oauth_token']);
    $container->setParameter(self::PARAMETER_MODULES, $config['modules']);
    $container->setParameter('austral_mcp.oauth.enabled', $config['oauth']['enabled']);
    $container->setParameter('austral_mcp.oauth.access_token_lifetime', $config['oauth']['access_token_lifetime']);
    $container->setParameter('austral_mcp.oauth.refresh_token_lifetime', $config['oauth']['refresh_token_lifetime']);
    $container->setParameter('austral_mcp.oauth.code_lifetime', $config['oauth']['code_lifetime']);
    $container->setParameter('austral_mcp.oauth.allowed_redirect_hosts', $config['oauth']['allowed_redirect_hosts']);
    $container->setParameter('austral_mcp.oauth.purge.unused_client_days', $config['oauth']['purge']['unused_client_days']);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');
    // The authorization server: its services are always loaded (its routes are imported with the others), they
    // answer 404 when OAuth is disabled; the entity managers of OAuth are lazy (no entity needed while disabled).
    $loader->load('oauth.yaml');
    // The tokens and the OAuth authorizations in the admin: "my account", the consent and the modules (Bridge/Admin)
    if ($this->isBundleEnabled($container, 'AustralAdminBundle'))
    {
      $loader->load('bridge/admin.yaml');
    }

    // The only automatic configuration: the tools and the providers of module actions of the application are tagged.
    $container->registerForAutoconfiguration(McpToolInterface::class)->addTag(self::TAG_TOOL);
    $container->registerForAutoconfiguration(McpModuleActionProviderInterface::class)->addTag(self::TAG_MODULE_ACTION_PROVIDER);
  }

  /**
   * checkPath
   * The path of the MCP server must stay outside of the admin (its firewall matches every URL starting with its path:
   * pattern ^%austral_admin.path%) and the admin outside of the MCP server, when both can answer on the same host:
   * the same host, or one of them on every host (austral_mcp.host or austral_admin.host not set). Refused then when
   * it is the path of the admin, starts with it, or is a parent of it; and always when the admin is at the root of
   * its host (path "/", parameter austral_admin.path ""): the MCP server needs another host. On two different hosts,
   * the paths are free. A path or a host of the admin that is not a string (unknown at this step) is not checked.
   *
   * @param string      $path      Path of the MCP server, valid (Configuration::PATH_PATTERN)
   * @param string|null $host      Host of the MCP server, valid, null for every host
   * @param mixed       $adminPath Parameter austral_admin.path, when admin-bundle is enabled ("" at the root)
   * @param mixed       $adminHost Parameter austral_admin.host, when admin-bundle is enabled ("" for every host)
   *
   * @return void
   *
   * @throws InvalidConfigurationException when the paths overlap on the same host
   */
  private function checkPath(string $path, ?string $host, mixed $adminPath, mixed $adminHost): void
  {
    if (!\is_string($adminPath) || str_contains($adminPath, '%'))
    {
      return;
    }
    $adminHost = \is_string($adminHost) ? strtolower(trim($adminHost)) : '';
    if (str_contains($adminHost, '%') || (null !== $host && '' !== $adminHost && $host !== $adminHost))
    {
      return;
    }
    $adminPath = '/'.trim($adminPath, '/');
    if ('/' === $adminPath || str_starts_with($path, $adminPath) || str_starts_with($adminPath, $path.'/'))
    {
      throw new InvalidConfigurationException(\sprintf('The path of the MCP server "austral_mcp.path" (%s) must be outside of the path of the admin "austral_admin.path" (%s), and the admin outside of it, or the MCP server must have another host than the admin ("austral_mcp.host").', $path, $adminPath));
    }
  }

  /**
   * checkHost
   * With OAuth, the MCP server needs its own host when the admin has one: the consent is a page of the admin (on its
   * host) and the issuer and the resource of the authorization server are those of the MCP server, which must be
   * known on the host of the admin (austral_mcp.host). Without OAuth, the admin can have a host and the MCP server
   * none. A host of the admin that is not a string (unknown at this step) is not checked.
   *
   * @param string|null $host         Host of the MCP server, valid, null for every host
   * @param mixed       $adminHost    Parameter austral_admin.host, when admin-bundle is enabled ("" for every host)
   * @param bool        $oauthEnabled austral_mcp.oauth.enabled
   *
   * @return void
   *
   * @throws \InvalidArgumentException when the admin has its own host, OAuth is enabled and the MCP server has no host
   */
  private function checkHost(?string $host, mixed $adminHost, bool $oauthEnabled): void
  {
    if (!$oauthEnabled || null !== $host || !\is_string($adminHost) || '' === trim($adminHost) || str_contains($adminHost, '%'))
    {
      return;
    }

    throw new \InvalidArgumentException(\sprintf('The admin has its own host "austral_admin.host" (%s) and OAuth is enabled ("austral_mcp.oauth.enabled"): define the host of the MCP server "austral_mcp.host" (e.g. mcp.example.com).', $adminHost));
  }

  /**
   * isBundleEnabled
   *
   * @param ContainerBuilder $container
   * @param string           $name      Name of the bundle in kernel.bundles
   *
   * @return bool
   */
  private function isBundleEnabled(ContainerBuilder $container, string $name): bool
  {
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

    return \is_array($bundles) && isset($bundles[$name]);
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_mcp';
  }
}
