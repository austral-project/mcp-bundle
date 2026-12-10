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

/**
 * Austral Mcp Read Only Tool Interface.
 *
 * A tool without module that only reads: it needs the scope mcp:read (Scope::READ) of an OAuth token. A tool that
 * does not implement it may change the content and needs mcp:write. Nothing to implement: the interface is the
 * declaration (the default, a tool that changes the content, is the safe one).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface McpReadOnlyToolInterface extends McpToolInterface
{
}
