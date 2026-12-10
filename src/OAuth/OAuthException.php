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

namespace Austral\McpBundle\OAuth;

use Symfony\Component\HttpFoundation\Response;

/**
 * Austral OAuth Exception.
 *
 * An error of the authorization server sent to the client: its code of RFC 6749 (and RFC 7591, RFC 7009, RFC 8707),
 * a description in English for the developer of the client (never a secret, never a detail of the server) and the
 * HTTP status of the response. An error of an authorization request is sent to the redirect URI of the client
 * (with "state" and "iss") only when the client and its redirect URI are valid: the exception has then this redirect
 * URI and the state of the request.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthException extends \RuntimeException
{
  public const string INVALID_REQUEST = 'invalid_request';

  public const string INVALID_CLIENT = 'invalid_client';

  public const string INVALID_GRANT = 'invalid_grant';

  public const string INVALID_SCOPE = 'invalid_scope';

  public const string INVALID_TARGET = 'invalid_target';

  public const string UNAUTHORIZED_CLIENT = 'unauthorized_client';

  public const string UNSUPPORTED_GRANT_TYPE = 'unsupported_grant_type';

  public const string UNSUPPORTED_RESPONSE_TYPE = 'unsupported_response_type';

  public const string UNSUPPORTED_TOKEN_TYPE = 'unsupported_token_type';

  public const string ACCESS_DENIED = 'access_denied';

  public const string INVALID_REDIRECT_URI = 'invalid_redirect_uri';

  public const string INVALID_CLIENT_METADATA = 'invalid_client_metadata';

  public const string TEMPORARILY_UNAVAILABLE = 'temporarily_unavailable';

  /**
   * OAuthException constructor
   *
   * @param string      $error       Code of the error
   * @param string      $description For the developer of the client, in English
   * @param int         $status      HTTP status of the response
   * @param string|null $redirectUri Redirect URI of a valid client, where an error of an authorization request is sent
   * @param string|null $state       State of the authorization request, sent back with the error
   */
  public function __construct(
    private readonly string $error,
    private readonly string $description,
    private readonly int $status = Response::HTTP_BAD_REQUEST,
    private readonly ?string $redirectUri = null,
    private readonly ?string $state = null,
  ) {
    parent::__construct($description);
  }

  /**
   * getError
   *
   * @return string
   */
  public function getError(): string
  {
    return $this->error;
  }

  /**
   * getDescription
   *
   * @return string
   */
  public function getDescription(): string
  {
    return $this->description;
  }

  /**
   * getStatus
   *
   * @return int
   */
  public function getStatus(): int
  {
    return $this->status;
  }

  /**
   * getRedirectUri
   *
   * @return string|null Null when the error is not sent to the client (shown to the user)
   */
  public function getRedirectUri(): ?string
  {
    return $this->redirectUri;
  }

  /**
   * getState
   *
   * @return string|null
   */
  public function getState(): ?string
  {
    return $this->state;
  }

  /**
   * toArray
   * Body of the JSON response of the error.
   *
   * @return array{error: string, error_description: string}
   */
  public function toArray(): array
  {
    return ['error' => $this->error, 'error_description' => $this->description];
  }
}
