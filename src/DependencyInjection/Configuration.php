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

use Austral\AdminBundle\DependencyInjection\Configuration as AdminConfiguration;
use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Tool\ToolRegistry;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Mcp Configuration.
 *
 * austral_mcp:
 *   path:                     path of the MCP server, /mcp by default, also the parameter %austral_mcp.path%: the
 *                             endpoint of the server, the endpoints of OAuth (<path>/oauth/...) and the protected
 *                             resource metadata (/.well-known/oauth-protected-resource<path>)
 *   host:                     host of the MCP server (mcp.example.com), none by default (every host), also the
 *                             parameter %austral_mcp.host% ("" without host): the server, the endpoints of OAuth and
 *                             the documents of discovery only answer on it, their URLs are generated on it
 *   modules:                  modules exposed to the AI, none by default (opt-in)
 *     <name>:                 free name, prefix of the tools (<name>_list, <name>_get, <name>_update)
 *       admin_module:         path of the module of the admin it is based on (required)
 *       description:          what the module holds, for the AI
 *       actions:              list, get, update: enabled by default
 *       fields:
 *         exclude:            fields of the form not exposed
 *         descriptions:       field => description for the AI, added to the help of the field
 *       extra_actions:        name => service or class implementing McpModuleActionInterface, false to disable
 *                             an action given by a provider (McpModuleActionProviderInterface)
 *   oauth:                    authorization server of the MCP server (OAuth 2.1), for the connectors of the AI
 *     enabled:                false by default: the personal access tokens only
 *     access_token_lifetime:  seconds, 1 hour by default (5 minutes to 1 day)
 *     refresh_token_lifetime: seconds, 30 days by default, from the last refresh (1 hour to 90 days)
 *     code_lifetime:          seconds, 60 by default (10 to 600)
 *     allowed_redirect_hosts: hosts of the redirect URIs of the clients (replaces the default list)
 *     purge:
 *       unused_client_days:   days before a client without authorization is deleted (1 to 365)
 *   entities:                 classes of the application (access_token, oauth_client, oauth_authorization,
 *                             oauth_code, oauth_token)
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Configuration implements ConfigurationInterface
{
  /**
   * Path of the MCP server, by default.
   */
  public const string PATH = '/mcp';

  /**
   * A path of the MCP server: segments of letters, digits, "_" and "-", each one after a "/", no "/" at the end.
   */
  public const string PATH_PATTERN = '#^(/[A-Za-z0-9_-]+)+$#D';

  /**
   * Seconds of an access token, by default.
   */
  public const int ACCESS_TOKEN_LIFETIME = 3600;

  /**
   * Seconds of a refresh token, by default.
   */
  public const int REFRESH_TOKEN_LIFETIME = 2592000;

  /**
   * Seconds of an authorization code, by default.
   */
  public const int CODE_LIFETIME = 60;

  /**
   * Days before a client without authorization is deleted, by default.
   */
  public const int UNUSED_CLIENT_DAYS = 30;

  /**
   * Hosts of the redirect URIs of the clients, by default: Claude (claude.ai), ChatGPT (chatgpt.com) and the native
   * clients on the loopback interface (Claude Code).
   */
  public const array ALLOWED_REDIRECT_HOSTS = ['claude.ai', 'chatgpt.com', 'localhost', '127.0.0.1'];

  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_mcp');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->children()
        ->scalarNode('path')
          ->info('Path of the MCP server (also the parameter %austral_mcp.path%), the endpoints of OAuth are under <path>/oauth')
          ->defaultValue(self::PATH)
          ->cannotBeEmpty()
          ->validate()
            ->ifTrue(static fn (mixed $path): bool => !\is_string($path) || 1 !== preg_match(self::PATH_PATTERN, $path))
            ->thenInvalid('The path of the MCP server must start with "/", must not end with "/" and must contain only letters, digits, "/", "_" and "-": %s.')
          ->end()
        ->end()
        ->scalarNode('host')
          ->defaultNull()
          ->info('Host of the MCP server (mcp.example.com), also the parameter %austral_mcp.host%: the server, the endpoints of OAuth and the documents of discovery only answer on it; null for every host')
          ->beforeNormalization()
            ->ifString()
            ->then(static fn (string $value): string => strtolower(trim($value)))
          ->end()
          ->validate()
            ->ifTrue(static fn (mixed $value): bool => null !== $value && (!\is_string($value) || 1 !== preg_match(AdminConfiguration::HOST_PATTERN, $value)))
            ->thenInvalid('The host of the MCP server must be a host name without scheme, port, path or placeholder (mcp.example.com), or null, %s given.')
          ->end()
        ->end()
        ->arrayNode('modules')
          ->info('Modules exposed to the AI, none by default; the key is the prefix of the tools')
          ->useAttributeAsKey('name')
          ->normalizeKeys(false)
          ->arrayPrototype()
            ->children()
              ->scalarNode('admin_module')->isRequired()->cannotBeEmpty()->info('Path of the module of the admin (e.g. news or security/users)')->end()
              ->scalarNode('description')->defaultNull()->info('What the module holds, for the AI')->end()
              ->arrayNode('actions')
                ->addDefaultsIfNotSet()
                ->children()
                  ->booleanNode(McpModuleDefinition::ACTION_LIST)->defaultTrue()->end()
                  ->booleanNode(McpModuleDefinition::ACTION_GET)->defaultTrue()->end()
                  ->booleanNode(McpModuleDefinition::ACTION_UPDATE)->defaultTrue()->end()
                ->end()
              ->end()
              ->arrayNode('fields')
                ->addDefaultsIfNotSet()
                ->children()
                  ->arrayNode('exclude')
                    ->info('Fields of the form of the admin module that the AI can neither read nor change')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                  ->end()
                  ->arrayNode('descriptions')
                    ->info('Field => description for the AI, added to the help of the field')
                    ->useAttributeAsKey('field')
                    ->normalizeKeys(false)
                    ->scalarPrototype()->cannotBeEmpty()->end()
                  ->end()
                ->end()
              ->end()
              ->arrayNode('extra_actions')
                ->info('Name => service id or class implementing McpModuleActionInterface; false disables an action given to the module by a provider (McpModuleActionProviderInterface)')
                ->useAttributeAsKey('name')
                ->normalizeKeys(false)
                ->scalarPrototype()->cannotBeEmpty()->end()
              ->end()
            ->end()
          ->end()
          ->validate()
            ->ifTrue(static fn (array $modules): bool => [] !== array_filter(array_keys($modules), static fn (int|string $name): bool => 1 !== preg_match(ToolRegistry::NAME_PATTERN, (string) $name)))
            ->thenInvalid('The names of the MCP modules must contain only letters, digits, "_" and "-": %s.')
          ->end()
        ->end()
        ->arrayNode('oauth')
          ->info('Authorization server of the MCP server (OAuth 2.1, PKCE S256, Dynamic Client Registration), for the connectors of the AI')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('enabled')->defaultFalse()->info('False: the personal access tokens only')->end()
            ->integerNode('access_token_lifetime')->defaultValue(self::ACCESS_TOKEN_LIFETIME)->min(300)->max(86400)->info('Seconds')->end()
            ->integerNode('refresh_token_lifetime')->defaultValue(self::REFRESH_TOKEN_LIFETIME)->min(3600)->max(7776000)->info('Seconds, from the last refresh (rotation)')->end()
            ->integerNode('code_lifetime')->defaultValue(self::CODE_LIFETIME)->min(10)->max(600)->info('Seconds')->end()
            ->arrayNode('allowed_redirect_hosts')
              ->info('Hosts of the redirect URIs of the clients, compared without the port; the list replaces the default one')
              ->defaultValue(self::ALLOWED_REDIRECT_HOSTS)
              ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
            ->arrayNode('purge')
              ->addDefaultsIfNotSet()
              ->children()
                ->integerNode('unused_client_days')->defaultValue(self::UNUSED_CLIENT_DAYS)->min(1)->max(365)->info('Days before a client without authorization is deleted by austral:mcp:oauth:purge')->end()
              ->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('entities')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('access_token')->cannotBeEmpty()->defaultValue('App\Entity\Austral\McpBundle\McpAccessToken')->end()
            ->scalarNode('oauth_client')->cannotBeEmpty()->defaultValue('App\Entity\Austral\McpBundle\McpOAuthClient')->end()
            ->scalarNode('oauth_authorization')->cannotBeEmpty()->defaultValue('App\Entity\Austral\McpBundle\McpOAuthAuthorization')->end()
            ->scalarNode('oauth_code')->cannotBeEmpty()->defaultValue('App\Entity\Austral\McpBundle\McpOAuthCode')->end()
            ->scalarNode('oauth_token')->cannotBeEmpty()->defaultValue('App\Entity\Austral\McpBundle\McpOAuthToken')->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
