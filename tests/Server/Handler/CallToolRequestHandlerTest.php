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
use Austral\McpBundle\Server\Handler\CallToolRequestHandler;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\McpBundle\Tests\Fixtures\Tool\StatsTool;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Request\ListToolsRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Mcp\Server\Session\EphemeralSession;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Call Tool Request Handler Test.
 *
 * "tools/call": the arguments are checked against the schema of the tool, the errors of the tool are sent to the
 * AI, translated, and any other error is logged and sent without its details.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CallToolRequestHandlerTest extends McpTestCase
{
  /**
   * Messages logged, with their context.
   *
   * @var list<array{string, array<array-key, mixed>}>
   */
  private array $logs = [];

  public function testItAnswersOnlyTheCallsOfTools(): void
  {
    $handler = $this->handler();

    self::assertTrue($handler->supports(new CallToolRequest('site_stats', [])));
    self::assertFalse($handler->supports(new ListToolsRequest()));
  }

  public function testAnObjectResultIsAlsoStructured(): void
  {
    $result = $this->toolResult($this->handler()->handle(self::request('stats', ['day' => 'today']), new EphemeralSession()));

    self::assertFalse($result['isError']);
    self::assertSame(['visits' => 42], $result['structuredContent']);
    self::assertSame('{"visits":42}', $result['content'][0]['text']);
  }

  public function testATextResult(): void
  {
    $result = $this->toolResult($this->handler()->handle(self::request('text'), new EphemeralSession()));

    self::assertSame([['type' => 'text', 'text' => 'Done.']], $result['content']);
    self::assertArrayNotHasKey('structuredContent', $result);
  }

  public function testTheArgumentsAreChecked(): void
  {
    $error = $this->handler()->handle(self::request('stats', ['month' => 12]), new EphemeralSession());

    self::assertInstanceOf(Error::class, $error);
    self::assertSame(Error::INVALID_PARAMS, $error->code);
    self::assertSame('The arguments of the tool "stats" are not valid.', $error->message);
    self::assertIsArray($error->data);
    self::assertArrayHasKey('validation_errors', $error->data);
  }

  public function testAnUnknownTool(): void
  {
    $error = $this->handler()->handle(self::request('unknown'), new EphemeralSession());

    self::assertInstanceOf(Error::class, $error);
    self::assertSame(Error::INVALID_PARAMS, $error->code);
    self::assertSame('The tool "unknown" does not exist or you are not allowed to use it.', $error->message);
  }

  public function testAnErrorOfTheToolIsTranslated(): void
  {
    $result = $this->toolResult($this->handler()->handle(self::request('failing'), new EphemeralSession()));

    self::assertTrue($result['isError']);
    self::assertSame('No entity with the id "day", or you are not allowed to read it.', $result['content'][0]['text']);
    self::assertSame([], $this->logs);
  }

  public function testAnInternalErrorIsLoggedWithoutDetailsForTheAi(): void
  {
    $result = $this->toolResult($this->handler()->handle(self::request('crashing'), new EphemeralSession()));

    self::assertTrue($result['isError']);
    self::assertSame([['type' => 'text', 'text' => 'The tool failed because of an error of the server.']], $result['content']);
    self::assertStringNotContainsString('Secret internal details', (string) json_encode($result));
    self::assertCount(1, $this->logs);
    self::assertSame('The MCP tool "{tool}" failed.', $this->logs[0][0]);
    self::assertInstanceOf(\RuntimeException::class, $this->logs[0][1]['exception']);
  }

  /**
   * handler
   *
   * @return CallToolRequestHandler
   */
  private function handler(): CallToolRequestHandler
  {
    $this->login('root');
    $registry = new ToolRegistry(
      $this->service(McpModuleRegistry::class),
      $this->service(ModuleToolFactory::class),
      [
        new StatsTool('stats'),
        new StatsTool('text', 'ROLE_ADMIN_ACCESS', 'Done.'),
        new StatsTool('failing', 'ROLE_ADMIN_ACCESS', 'fail'),
        new StatsTool('crashing', 'ROLE_ADMIN_ACCESS', 'crash'),
      ],
      $this->service(AuthorizationCheckerInterface::class),
      $this->service(RequestStack::class),
    );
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

    return new CallToolRequestHandler($registry, new SchemaValidator(), $this->service(McpTranslator::class), $logger);
  }

  /**
   * request
   *
   * @param string               $name
   * @param array<string, mixed> $arguments
   *
   * @return CallToolRequest
   */
  private static function request(string $name, array $arguments = []): CallToolRequest
  {
    return new CallToolRequest($name, $arguments)->withId(1);
  }

  /**
   * toolResult
   *
   * @param Response<CallToolResult>|Error $response
   *
   * @return array<string, mixed>
   */
  private function toolResult(Response|Error $response): array
  {
    self::assertInstanceOf(Response::class, $response);
    self::assertInstanceOf(CallToolResult::class, $response->result);
    $result = json_decode((string) json_encode($response->result), true);
    self::assertIsArray($result);

    return $result;
  }
}
