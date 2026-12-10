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
use Mcp\Server\Exception\InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Metadata Controller.
 *
 * The public documents of discovery, computed from the host of the request (OAuthEndpoints):
 *
 *   - protectedResource: the protected resource metadata of the MCP server (RFC 9728), at
 *     /.well-known/oauth-protected-resource<path> (<path>: the path of the MCP server, austral_mcp.path, /mcp by
 *     default) and at the root
 *     /.well-known/oauth-protected-resource; built by ProtectedResourceMetadata of mcp/sdk;
 *   - authorizationServer: the metadata of the authorization server (RFC 8414), at
 *     /.well-known/oauth-authorization-server (the issuer has no path).
 *
 * Not found (404) when OAuth is not available: disabled, the request is neither HTTPS nor on a loopback host, or
 * framework.trusted_hosts is not configured (OAuthEndpoints::isAvailable()).
 *
 * The documents depend on the host of the request: they are cached by the client only (Cache-Control: private),
 * never by a shared cache (a proxy or a CDN that does not key its cache by host must not serve them to another
 * client).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class MetadataController
{
  /**
   * Seconds the documents may be kept by a client.
   */
  public const int MAX_AGE = 3600;

  /**
   * MetadataController constructor
   *
   * @param OAuthEndpoints $endpoints
   */
  public function __construct(
    private readonly OAuthEndpoints $endpoints,
  ) {
  }

  /**
   * protectedResource
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when OAuth is not available
   */
  public function protectedResource(Request $request): Response
  {
    $this->checkAvailable($request);
    try
    {
      $metadata = $this->endpoints->protectedResourceMetadata($request);
    }
    catch (InvalidArgumentException $exception)
    {
      throw new NotFoundHttpException('The MCP server is not served over HTTPS.', $exception);
    }

    return $this->json($metadata->jsonSerialize());
  }

  /**
   * authorizationServer
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws NotFoundHttpException when OAuth is not available
   */
  public function authorizationServer(Request $request): Response
  {
    $this->checkAvailable($request);

    return $this->json($this->endpoints->authorizationServerMetadata($request));
  }

  /**
   * checkAvailable
   *
   * @param Request $request
   *
   * @return void
   *
   * @throws NotFoundHttpException when OAuth is not available
   */
  private function checkAvailable(Request $request): void
  {
    if (!$this->endpoints->isAvailable($request))
    {
      throw new NotFoundHttpException('OAuth is not available.');
    }
  }

  /**
   * json
   * A JSON document that any origin may read (the clients of the AI running in a browser included), kept by the
   * client only (private: it depends on the host of the request).
   *
   * @param array<string, mixed> $data
   *
   * @return JsonResponse
   */
  private function json(array $data): JsonResponse
  {
    $response = new JsonResponse($data);
    $response->setEncodingOptions(\JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
    $response->setPrivate();
    $response->setMaxAge(self::MAX_AGE);
    $response->headers->set('Access-Control-Allow-Origin', '*');

    return $response;
  }
}
