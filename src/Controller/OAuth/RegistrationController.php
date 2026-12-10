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

use Austral\McpBundle\OAuth\ClientRegistrar;
use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\OAuth\OAuthException;
use Random\RandomException;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Austral Registration Controller.
 *
 * The registration endpoint of the authorization server (Dynamic Client Registration, RFC 7591): POST of a JSON
 * object, answered with the client registered (201) or an error (400, invalid_redirect_uri or
 * invalid_client_metadata). Public, so limited by client IP (rate limiter "austral_mcp_oauth_registration",
 * 429 with Retry-After beyond): the full IPv4 address, the /64 network of an IPv6 address (a client usually has a
 * whole /64 and could change its address at each request). The client IP is the one of Symfony: behind a proxy,
 * framework.trusted_proxies must list the real proxies only. Not found (404) when OAuth is not available.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class RegistrationController
{
  /**
   * Bytes of the body of a registration, at most.
   */
  public const int MAX_BODY_LENGTH = 16384;

  /**
   * RegistrationController constructor
   *
   * @param OAuthEndpoints              $endpoints
   * @param ClientRegistrar             $registrar
   * @param RateLimiterFactoryInterface $limiter
   */
  public function __construct(
    private readonly OAuthEndpoints $endpoints,
    private readonly ClientRegistrar $registrar,
    private readonly RateLimiterFactoryInterface $limiter,
  ) {
  }

  /**
   * __invoke
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when OAuth is not available
   * @throws RandomException       when no source of randomness is available
   */
  public function __invoke(Request $request): Response
  {
    if (!$this->endpoints->isAvailable($request))
    {
      throw new NotFoundHttpException('OAuth is not available.');
    }
    $limit = $this->limiter->create(self::limiterKey($request->getClientIp()))->consume();
    if (!$limit->isAccepted())
    {
      $exception = new OAuthException(OAuthException::TEMPORARILY_UNAVAILABLE, 'Too many registrations: try again later.', Response::HTTP_TOO_MANY_REQUESTS);
      $response = self::error($exception);
      $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

      return $response;
    }

    try
    {
      $content = $request->getContent();
      $metadata = \strlen($content) <= self::MAX_BODY_LENGTH ? json_decode($content, true, 16) : null;
      if (!\is_array($metadata) || array_is_list($metadata) && [] !== $metadata)
      {
        throw new OAuthException(OAuthException::INVALID_CLIENT_METADATA, 'The body must be a JSON object.');
      }
      $client = $this->registrar->register($metadata);
    }
    catch (OAuthException $exception)
    {
      return self::error($exception);
    }

    return new JsonResponse(ClientRegistrar::response($client), Response::HTTP_CREATED, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
  }

  /**
   * limiterKey
   * The key of the rate limiter: the full IPv4 address, the /64 network of an IPv6 address.
   *
   * @param string|null $ip
   *
   * @return string
   */
  public static function limiterKey(?string $ip): string
  {
    if (null === $ip || false === inet_pton($ip))
    {
      return 'unknown';
    }

    return IpUtils::anonymize($ip, 0, 8);
  }

  /**
   * error
   *
   * @param OAuthException $exception
   *
   * @return JsonResponse
   */
  private static function error(OAuthException $exception): JsonResponse
  {
    return new JsonResponse($exception->toArray(), $exception->getStatus(), ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
  }
}
