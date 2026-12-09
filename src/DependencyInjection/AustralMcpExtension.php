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

use Austral\McpBundle\Entity\Interfaces\McpAccessTokenInterface;
use Austral\McpBundle\Tool\McpToolInterface;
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
   * Tag of the tools that are not based on a module (McpToolInterface).
   */
  public const string TAG_TOOL = 'austral.mcp.tool';

  /**
   * {@inheritDoc}
   */
  public function prepend(ContainerBuilder $container): void
  {
    // The interface of the association is resolved before the configuration of the application.
    $config = $this->processConfiguration(new Configuration(), $container->getExtensionConfig($this->getAlias()));
    if ($container->hasExtension('doctrine'))
    {
      $container->prependExtensionConfig('doctrine', [
        'orm' => [
          'resolve_target_entities' => [
            McpAccessTokenInterface::class => $config['entities']['access_token'],
          ],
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
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $container->setParameter('austral.entity.mcp_access_token.class', $config['entities']['access_token']);
    $container->setParameter(self::PARAMETER_MODULES, $config['modules']);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');

    // The only automatic configuration: the tools of the application are tagged.
    $container->registerForAutoconfiguration(McpToolInterface::class)->addTag(self::TAG_TOOL);
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_mcp';
  }
}
