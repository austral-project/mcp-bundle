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

namespace Austral\McpBundle\Tests\Server\Handler;

use Austral\McpBundle\Module\McpModuleRegistry;
use Austral\McpBundle\Module\ModuleToolFactory;
use Austral\McpBundle\Server\Handler\ListToolsRequestHandler;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tests\Fixtures\Tool\StatsTool;
use Austral\McpBundle\Tool\McpToolInterface;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Request\ListToolsRequest;
use Mcp\Schema\Result\ListToolsResult;
use Mcp\Server\Session\EphemeralSession;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral List Tools Request Handler Test.
 *
 * "tools/list": the tools granted to the user, in one page; an error while they are built is logged and sent as an
 * internal error, without its details.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ListToolsRequestHandlerTest extends McpTestCase
{
  /**
   * Messages logged, with their context.
   *
   * @var list<array{string, array<array-key, mixed>}>
   */
  private array $logs = [];

  public function testItAnswersOnlyTheListOfTools(): void
  {
    $handler = $this->handler([new StatsTool()]);

    self::assertTrue($handler->supports(new ListToolsRequest()));
    self::assertFalse($handler->supports(new CallToolRequest('site_stats', [])));
  }

  public function testTheToolsGrantedToTheUser(): void
  {
    $response = $this->handler([new StatsTool('admin_stats'), new StatsTool('root_stats', 'ROLE_ROOT')], 'visitor')->handle(self::request(), new EphemeralSession());

    self::assertInstanceOf(Response::class, $response);
    self::assertSame(1, $response->getId());
    self::assertInstanceOf(ListToolsResult::class, $response->result);
    self::assertSame(['admin_stats'], array_map(static fn ($tool): string => $tool->name, $response->result->tools));
    self::assertNull($response->result->nextCursor);
    self::assertSame([], $this->logs);
  }

  public function testAnInternalErrorIsLoggedWithoutDetailsForTheAi(): void
  {
    // A tool with an invalid name: the registry fails while the tools are built
    $error = $this->handler([new StatsTool('site stats')])->handle(self::request(), new EphemeralSession());

    self::assertInstanceOf(Error::class, $error);
    self::assertSame(1, $error->getId());
    self::assertSame(Error::INTERNAL_ERROR, $error->code);
    self::assertSame('The list of the tools could not be built because of an error of the server. Try again later.', $error->message);
    self::assertNull($error->data);
    self::assertStringNotContainsString('site stats', (string) json_encode($error));
    self::assertStringNotContainsString(StatsTool::class, (string) json_encode($error));
    self::assertCount(1, $this->logs);
    self::assertSame('The MCP tools could not be listed.', $this->logs[0][0]);
    self::assertInstanceOf(\LogicException::class, $this->logs[0][1]['exception']);
  }

  public function testWithoutLoggerTheErrorIsStillSent(): void
  {
    $this->login('root');
    $handler = new ListToolsRequestHandler($this->registry([new StatsTool('site stats')]), $this->service(McpTranslator::class));
    $error = $handler->handle(self::request(), new EphemeralSession());

    self::assertInstanceOf(Error::class, $error);
    self::assertSame(Error::INTERNAL_ERROR, $error->code);
  }

  /**
   * handler
   *
   * @param list<McpToolInterface> $tools
   * @param string                 $username
   *
   * @return ListToolsRequestHandler
   */
  private function handler(array $tools, string $username = 'root'): ListToolsRequestHandler
  {
    $this->login($username);
    $logs = &$this->logs;
    $logger = new class($logs) extends AbstractLogger {
      /**
       * Logger constructor
       *
       * @param list<array{string, array<array-key, mixed>}> $logs
       */
      public function __construct(private array &$logs)
      {
      }

      /**
       * {@inheritDoc}
       *
       * @param string|\Stringable       $message
       * @param array<array-key, mixed> $context
       */
      public function log($level, $message, array $context = []): void
      {
        $this->logs[] = [(string) $message, $context];
      }
    };

    return new ListToolsRequestHandler($this->registry($tools), $this->service(McpTranslator::class), $logger);
  }

  /**
   * registry
   * A registry without MCP module, with the tools given.
   *
   * @param list<McpToolInterface> $tools
   *
   * @return ToolRegistry
   */
  private function registry(array $tools): ToolRegistry
  {
    return new ToolRegistry(
      new McpModuleRegistry([]),
      $this->service(ModuleToolFactory::class),
      $tools,
      $this->service(AuthorizationCheckerInterface::class),
      $this->service(RequestStack::class),
    );
  }

  /**
   * request
   *
   * @return ListToolsRequest
   */
  private static function request(): ListToolsRequest
  {
    return new ListToolsRequest()->withId(1);
  }
}
