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

namespace Austral\McpBundle;

use Austral\McpBundle\DependencyInjection\Compiler\McpModulePass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral Mcp Bundle.
 *
 * MCP server of the site: the AI of the user (Claude, ChatGPT, Mistral...) connects to it as a connector and acts
 * on the content through the modules of the admin, with the rights of the user. Its resources follow the structure
 * recommended by Symfony, at the root of the package: config/ and translations/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralMcpBundle extends Bundle
{
  /**
   * {@inheritDoc}
   */
  public function build(ContainerBuilder $container): void
  {
    parent::build($container);
    // After ModuleRegistryPass (admin-bundle, priority 0): the modules of the admin are known.
    $container->addCompilerPass(new McpModulePass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, McpModulePass::PRIORITY);
  }

  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/ and translations/ are at the root of the bundle
    return \dirname(__DIR__);
  }
}
