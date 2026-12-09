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

namespace Austral\McpBundle\Server\Handler;

use Austral\McpBundle\Tool\RegisteredTool;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\ListToolsRequest;
use Mcp\Schema\Result\ListToolsResult;
use Mcp\Schema\Tool;
use Mcp\Server\Handler\Request\RequestHandlerInterface;
use Mcp\Server\Session\SessionInterface;
use Psr\Log\LoggerInterface;

/**
 * Austral List Tools Request Handler.
 *
 * Answers "tools/list" with the tools granted to the user (ToolRegistry), in one page: the tools are built for the
 * user of the request, the registry of the MCP SDK is not used. An error while they are built is logged and sent as
 * an internal error (mcp.errors.list_failed), without its details.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @implements RequestHandlerInterface<ListToolsResult>
 */
final class ListToolsRequestHandler implements RequestHandlerInterface
{
  /**
   * ListToolsRequestHandler constructor
   *
   * @param ToolRegistry         $tools
   * @param McpTranslator        $translator
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ToolRegistry $tools,
    private readonly McpTranslator $translator,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function supports(Request $request): bool
  {
    return $request instanceof ListToolsRequest;
  }

  /**
   * {@inheritDoc}
   *
   * @return Response<ListToolsResult>|Error
   */
  public function handle(Request $request, SessionInterface $session): Response|Error
  {
    try
    {
      $tools = array_values(array_map(static fn (RegisteredTool $tool): Tool => $tool->getDefinition(), $this->tools->all()));
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The MCP tools could not be listed.', ['exception' => $exception]);

      return Error::forInternalError($this->translator->trans('mcp.errors.list_failed'), $request->getId());
    }

    return new Response($request->getId(), new ListToolsResult($tools));
  }
}
