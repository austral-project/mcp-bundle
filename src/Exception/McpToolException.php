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

namespace Austral\McpBundle\Exception;

/**
 * Austral Mcp Tool Exception.
 *
 * An error of a tool that the AI may read: its message is a translation key (domain austral) translated with its
 * parameters, and the details (validation errors by field) are sent with it. Nothing internal goes in it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class McpToolException extends \RuntimeException
{
  /**
   * McpToolException constructor
   *
   * @param string                $messageKey Translation key of the message (domain austral)
   * @param array<string, string> $parameters Parameters of the translation
   * @param array<string, mixed>  $details    Details for the AI (errors by field...)
   * @param \Throwable|null       $previous
   */
  public function __construct(
    private readonly string $messageKey,
    private readonly array $parameters = [],
    private readonly array $details = [],
    ?\Throwable $previous = null,
  ) {
    parent::__construct($messageKey, 0, $previous);
  }

  /**
   * getMessageKey
   *
   * @return string
   */
  public function getMessageKey(): string
  {
    return $this->messageKey;
  }

  /**
   * getParameters
   *
   * @return array<string, string>
   */
  public function getParameters(): array
  {
    return $this->parameters;
  }

  /**
   * getDetails
   *
   * @return array<string, mixed>
   */
  public function getDetails(): array
  {
    return $this->details;
  }
}
