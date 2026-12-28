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

namespace Austral\McpBundle\Tool;

use Austral\McpBundle\Module\McpModuleDefinition;
use Austral\McpBundle\Module\McpModuleRegistry;
use Austral\McpBundle\Module\ModuleContext;
use Austral\McpBundle\Module\ModuleToolFactory;
use Austral\McpBundle\OAuth\Scope;
use Mcp\Schema\Tool;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Tool Registry.
 *
 * The tools of the MCP server granted to the user of the request: the tools of the MCP modules, then the services
 * tagged "austral.mcp.tool". They are built at their first use (never when the services are built) and kept for
 * the request, as the context of each MCP module (built once per module); reset() (kernel.reset) forgets them
 * between two requests of a long-running process.
 *
 * The scopes of the request (an OAuth token) restrict them too, on top of the rights of the user: a tool that
 * needs a scope the request has not (requiredScope()) is not granted. mcp:read is enough for <module>_list,
 * <module>_get, the extra actions implementing McpReadOnlyModuleActionInterface and the tools implementing
 * McpReadOnlyToolInterface; the other tools need mcp:write.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ToolRegistry implements ResetInterface
{
  /**
   * Names of the tools, of the MCP modules and of the tools without module: letters, digits, "_" and "-" (the
   * characters of the names of tools of MCP), from a letter or a digit.
   */
  public const string NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]*$/D';

  /**
   * Length of the names of the tools of MCP, at most.
   */
  public const int NAME_MAX_LENGTH = 128;

  /**
   * Every tool by name, once index() was called: [definition, action] for a tool of an MCP module, the service
   * for a tool without module.
   *
   * @var array<string, array{0: McpModuleDefinition, 1: string}|McpToolInterface>|null
   */
  private ?array $index = null;

  /**
   * Tools granted to the user, by name, once all() was called.
   *
   * @var array<string, RegisteredTool>|null
   */
  private ?array $granted = null;

  /**
   * Context of each MCP module for the request, by name of module (built once per module).
   *
   * @var array<string, ModuleContext|null>
   */
  private array $contexts = [];

  /**
   * ToolRegistry constructor
   *
   * @param McpModuleRegistry             $modules
   * @param ModuleToolFactory             $moduleTools
   * @param iterable<McpToolInterface>    $tools                Services tagged austral.mcp.tool
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param RequestStack                  $requestStack
   */
  public function __construct(
    private readonly McpModuleRegistry $modules,
    private readonly ModuleToolFactory $moduleTools,
    private readonly iterable $tools,
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly RequestStack $requestStack,
  ) {
  }

  /**
   * isValidName
   *
   * @param string $name
   *
   * @return bool True for a valid name of tool: NAME_PATTERN, NAME_MAX_LENGTH characters at most
   */
  public static function isValidName(string $name): bool
  {
    return 1 === preg_match(self::NAME_PATTERN, $name) && \strlen($name) <= self::NAME_MAX_LENGTH;
  }

  /**
   * all
   *
   * @return array<string, RegisteredTool> Tools granted to the user, by name
   */
  public function all(): array
  {
    if (null === $this->granted)
    {
      $this->granted = [];
      foreach (array_keys($this->index()) as $name)
      {
        if (null !== ($tool = $this->build($name)))
        {
          $this->granted[$name] = $tool;
        }
      }
    }

    return $this->granted;
  }

  /**
   * get
   * Builds only the tool asked (a call does not build the schemas of the other tools).
   *
   * @param string $name
   *
   * @return RegisteredTool|null Null when the tool does not exist or is not granted to the user
   */
  public function get(string $name): ?RegisteredTool
  {
    if (null !== $this->granted)
    {
      return $this->granted[$name] ?? null;
    }

    return isset($this->index()[$name]) ? $this->build($name) : null;
  }

  /**
   * requiredScope
   * The scope a tool needs, without building it.
   *
   * @param string $name
   *
   * @return string|null Scope::READ or Scope::WRITE, null when the tool does not exist
   */
  public function requiredScope(string $name): ?string
  {
    $entry = $this->index()[$name] ?? null;
    if (null === $entry)
    {
      return null;
    }
    if ($entry instanceof McpToolInterface)
    {
      return $entry instanceof McpReadOnlyToolInterface ? Scope::READ : Scope::WRITE;
    }

    return $this->moduleTools->isReadOnly($entry[0], $entry[1]) ? Scope::READ : Scope::WRITE;
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->index = null;
    $this->granted = null;
    $this->contexts = [];
  }

  /**
   * index
   * Every tool by name, without building any: the tools of the MCP modules, then the services tagged
   * "austral.mcp.tool".
   *
   * @return array<string, array{0: McpModuleDefinition, 1: string}|McpToolInterface>
   *
   * @throws \LogicException when two tools have the same name or a tool has an invalid name
   */
  private function index(): array
  {
    if (null === $this->index)
    {
      $index = [];
      foreach ($this->modules->all() as $definition)
      {
        foreach ($this->moduleTools->names($definition) as $name => $action)
        {
          // The configuration of two MCP modules cannot give the same name (McpModulePass), the actions of the
          // providers can
          if (isset($index[$name]))
          {
            throw new \LogicException(\sprintf('Two MCP tools are named "%s" (the MCP modules "%s" and "%s").', $name, $index[$name][0]->getName(), $definition->getName()));
          }
          $index[$name] = [$definition, $action];
        }
      }
      foreach ($this->tools as $tool)
      {
        $name = $tool->getName();
        if (!self::isValidName($name))
        {
          throw new \LogicException(\sprintf('The name "%s" of the MCP tool %s must contain only letters, digits, "_" and "-", from a letter or a digit (%d characters at most).', $name, $tool::class, self::NAME_MAX_LENGTH));
        }
        if (isset($index[$name]))
        {
          throw new \LogicException(\sprintf('Two MCP tools are named "%s" (%s and %s).', $name, $tool::class, \is_array($index[$name]) ? \sprintf('the MCP module "%s"', $index[$name][0]->getName()) : $index[$name]::class));
        }
        $index[$name] = $tool;
      }
      $this->index = $index;
    }

    return $this->index;
  }

  /**
   * build
   *
   * @param string $name Name of a tool of the index
   *
   * @return RegisteredTool|null Null when the tool is not granted to the user, or needs a scope the request has not
   */
  private function build(string $name): ?RegisteredTool
  {
    $scopes = Scope::fromRequest($this->requestStack->getMainRequest());
    if (null !== $scopes && !Scope::grants($scopes, (string) $this->requiredScope($name)))
    {
      return null;
    }
    $entry = $this->index()[$name];
    if ($entry instanceof McpToolInterface)
    {
      return $this->authorizationChecker->isGranted($entry->getRequiredRole()) ? $this->register($entry) : null;
    }
    [$definition, $action] = $entry;
    if (!\array_key_exists($definition->getName(), $this->contexts))
    {
      $this->contexts[$definition->getName()] = $this->moduleTools->context($definition);
    }
    $context = $this->contexts[$definition->getName()];

    return null !== $context ? $this->moduleTools->create($context, $action) : null;
  }

  /**
   * register
   *
   * @param McpToolInterface $tool
   *
   * @return RegisteredTool
   */
  private function register(McpToolInterface $tool): RegisteredTool
  {
    return new RegisteredTool(
      new Tool($tool->getName(), null, $tool->getInputSchema(), $tool->getDescription(), null),
      static fn (array $arguments): array|string => $tool->execute($arguments),
    );
  }
}
