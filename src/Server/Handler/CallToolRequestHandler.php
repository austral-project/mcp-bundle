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

use Austral\McpBundle\Exception\McpToolException;
use Austral\McpBundle\Tool\ToolRegistry;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Mcp\Server\Handler\Request\RequestHandlerInterface;
use Mcp\Server\Session\SessionInterface;
use Psr\Log\LoggerInterface;

/**
 * Austral Call Tool Request Handler.
 *
 * Answers "tools/call": the tool is looked for among the tools granted to the user (an unknown tool and a tool not
 * granted get the same answer), its arguments are checked against its input schema, then it runs. The errors the
 * AI may read (McpToolException) are sent as errors of the tool, translated; any other error (while the tool is
 * built, runs or its result is encoded) is logged and sent as an internal error, without its details.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @implements RequestHandlerInterface<CallToolResult>
 */
final class CallToolRequestHandler implements RequestHandlerInterface
{
  /**
   * CallToolRequestHandler constructor
   *
   * @param ToolRegistry         $tools
   * @param SchemaValidator      $validator
   * @param McpTranslator        $translator
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private readonly ToolRegistry $tools,
    private readonly SchemaValidator $validator,
    private readonly McpTranslator $translator,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function supports(Request $request): bool
  {
    return $request instanceof CallToolRequest;
  }

  /**
   * {@inheritDoc}
   *
   * @return Response<CallToolResult>|Error
   */
  public function handle(Request $request, SessionInterface $session): Response|Error
  {
    \assert($request instanceof CallToolRequest);
    try
    {
      $tool = $this->tools->get($request->name);
      if (null === $tool)
      {
        return Error::forInvalidParams($this->translator->trans('mcp.errors.unknown_tool', ['%tool%' => $request->name]), $request->getId());
      }
      $errors = $this->validator->validateAgainstJsonSchema(self::toJson($request->arguments), $tool->getDefinition()->inputSchema);
      if ([] !== $errors)
      {
        return Error::forInvalidParams($this->translator->trans('mcp.errors.arguments', ['%tool%' => $request->name]), $request->getId(), ['validation_errors' => $errors]);
      }

      $result = $tool->execute(self::toArray($request->arguments));
      if (\is_string($result))
      {
        return new Response($request->getId(), new CallToolResult([new TextContent($result)]));
      }

      return new Response($request->getId(), new CallToolResult([new TextContent(self::encode($result))], structuredContent: $result));
    }
    catch (McpToolException $exception)
    {
      $content = [new TextContent($this->translator->trans($exception->getMessageKey(), $exception->getParameters()))];
      if ([] !== $exception->getDetails())
      {
        $content[] = new TextContent(self::encode($exception->getDetails()));
      }

      return new Response($request->getId(), CallToolResult::error($content));
    }
    catch (\Throwable $exception)
    {
      $this->logger?->error('The MCP tool "{tool}" failed.', ['tool' => $request->name, 'exception' => $exception]);

      return new Response($request->getId(), CallToolResult::error([new TextContent($this->translator->trans('mcp.errors.internal'))]));
    }
  }

  /**
   * encode
   *
   * @param array<array-key, mixed> $value
   *
   * @return string JSON
   */
  private static function encode(array $value): string
  {
    return json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR);
  }

  /**
   * toJson
   * Arguments as the JSON Schema validator reads them: the JSON objects as objects, even when empty.
   *
   * @param array<string, mixed> $arguments
   *
   * @return mixed
   */
  private static function toJson(array $arguments): mixed
  {
    return json_decode(json_encode((object) $arguments, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), false, 512, \JSON_THROW_ON_ERROR);
  }

  /**
   * toArray
   * Arguments as the tools read them: the JSON objects (\stdClass for the SDK) as arrays with string keys.
   *
   * @param array<string, mixed> $arguments
   *
   * @return array<string, mixed>
   */
  private static function toArray(array $arguments): array
  {
    $array = json_decode(json_encode((object) $arguments, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), true, 512, \JSON_THROW_ON_ERROR);

    return \is_array($array) ? $array : [];
  }
}
