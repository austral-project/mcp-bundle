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

namespace Austral\McpBundle\Server;

use Austral\McpBundle\Server\Handler\CallToolRequestHandler;
use Austral\McpBundle\Server\Handler\ListToolsRequestHandler;
use Mcp\Schema\ServerCapabilities;
use Mcp\Server\Server;
use Psr\Log\LoggerInterface;

/**
 * Austral Mcp Server Factory.
 *
 * Builds the MCP server (mcp/sdk) of a request: tools only, served by the handlers of the bundle, without session
 * (each HTTP request carries what is needed to answer it, the servers need no shared store). A server is built for
 * each request: nothing of a request stays in a shared service.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpServerFactory
{
  /**
   * Name of the server given to the clients.
   */
  public const string NAME = 'Austral';

  /**
   * Version of the server given to the clients.
   */
  public const string VERSION = '4.0';

  /**
   * McpServerFactory constructor
   *
   * @param ListToolsRequestHandler $listTools
   * @param CallToolRequestHandler  $callTool
   * @param LoggerInterface|null    $logger
   */
  public function __construct(
    private readonly ListToolsRequestHandler $listTools,
    private readonly CallToolRequestHandler $callTool,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * create
   *
   * @return Server
   */
  public function create(): Server
  {
    $builder = Server::builder()
      ->setServerInfo(self::NAME, self::VERSION)
      ->setCapabilities(new ServerCapabilities(tools: true, toolsListChanged: false, resources: false, prompts: false))
      ->addRequestHandlers([$this->listTools, $this->callTool]);
    if (null !== $this->logger)
    {
      $builder->setLogger($this->logger);
    }

    return $builder->build();
  }
}
