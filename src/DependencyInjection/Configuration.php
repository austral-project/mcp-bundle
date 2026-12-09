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

use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Tool\ToolRegistry;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Mcp Configuration.
 *
 * austral_mcp:
 *   modules:                  modules exposed to the AI, none by default (opt-in)
 *     <name>:                 free name, prefix of the tools (<name>_list, <name>_get, <name>_update)
 *       admin_module:         path of the module of the admin it is based on (required)
 *       description:          what the module holds, for the AI
 *       actions:              list, get, update: enabled by default
 *       fields:
 *         exclude:            fields of the form not exposed
 *         descriptions:       field => description for the AI, added to the help of the field
 *       extra_actions:        name => service or class implementing McpModuleActionInterface
 *   entities:                 classes of the application (access_token)
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Configuration implements ConfigurationInterface
{
  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_mcp');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->children()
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
                ->info('Name => service id or class implementing McpModuleActionInterface')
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
        ->arrayNode('entities')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('access_token')->cannotBeEmpty()->defaultValue('App\Entity\Austral\McpBundle\McpAccessToken')->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
