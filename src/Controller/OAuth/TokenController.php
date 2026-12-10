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

namespace Austral\McpBundle\Controller\OAuth;

use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\OAuth\OAuthException;
use Austral\McpBundle\OAuth\TokenService;
use Random\RandomException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Token Controller.
 *
 * The token endpoint (token) and the revocation endpoint (revoke, RFC 7009) of the authorization server: POST of
 * a form (application/x-www-form-urlencoded, RFC 6749, section 4.1.3), handled by the TokenService. The answers are
 * JSON and never kept (Cache-Control: no-store); an error has its code of RFC 6749 (invalid_grant for a code or a
 * refresh token refused). Not found (404) when OAuth is not available.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TokenController
{
  /**
   * Type of the body of the requests.
   */
  public const string CONTENT_TYPE = 'application/x-www-form-urlencoded';

  /**
   * TokenController constructor
   *
   * @param OAuthEndpoints $endpoints
   * @param TokenService   $tokens
   */
  public function __construct(
    private readonly OAuthEndpoints $endpoints,
    private readonly TokenService $tokens,
  ) {
  }

  /**
   * token
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when OAuth is not available
   * @throws RandomException       when no source of randomness is available
   */
  public function token(Request $request): Response
  {
    try
    {
      $response = $this->tokens->token($this->parameters($request));
    }
    catch (OAuthException $exception)
    {
      return self::json($exception->toArray(), $exception->getStatus());
    }

    return self::json($response);
  }

  /**
   * revoke
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when OAuth is not available
   */
  public function revoke(Request $request): Response
  {
    try
    {
      $this->tokens->revoke($this->parameters($request));
    }
    catch (OAuthException $exception)
    {
      return self::json($exception->toArray(), $exception->getStatus());
    }

    return new Response('', Response::HTTP_OK, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
  }

  /**
   * parameters
   * The parameters of the form, strings only (a parameter given as an array is refused).
   *
   * @param Request $request
   *
   * @return array<array-key, mixed>
   *
   * @throws NotFoundHttpException when OAuth is not available
   * @throws OAuthException        invalid_request when the body is not a form
   */
  private function parameters(Request $request): array
  {
    if (!$this->endpoints->isAvailable($request))
    {
      throw new NotFoundHttpException('OAuth is not available.');
    }
    $type = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]));
    if (self::CONTENT_TYPE !== $type)
    {
      throw new OAuthException(OAuthException::INVALID_REQUEST, \sprintf('The body must be %s.', self::CONTENT_TYPE));
    }
    $parameters = $request->request->all();
    foreach ($parameters as $value)
    {
      if (!\is_string($value))
      {
        throw new OAuthException(OAuthException::INVALID_REQUEST, 'A parameter is given as an array.');
      }
    }

    return $parameters;
  }

  /**
   * json
   *
   * @param array<string, int|string> $data
   * @param int                       $status
   *
   * @return JsonResponse
   */
  private static function json(array $data, int $status = Response::HTTP_OK): JsonResponse
  {
    return new JsonResponse($data, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
  }
}
