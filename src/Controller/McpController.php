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

namespace Austral\McpBundle\Controller;

use Austral\McpBundle\Server\McpServerFactory;
use Austral\McpBundle\Translation\McpTranslator;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PsrHttpMessage\HttpFoundationFactoryInterface;
use Symfony\Bridge\PsrHttpMessage\HttpMessageFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\AuthenticationTrustResolverInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Austral Mcp Controller.
 *
 * The endpoint of the MCP server (route austral_mcp, /mcp by default), Streamable HTTP transport of mcp/sdk: the
 * Symfony request is converted to PSR-7, served by the server of the request and the PSR-7 response converted back
 * without reading its body (a streamed answer stays streamed). The user is authenticated by the firewall of the
 * application (access token, see the recipe), before this controller; as a defense in depth, a request without a
 * user fully authenticated is refused here too (401, JSON-RPC error), whatever the configuration of security.yaml.
 * The token is checked by the trust resolver, not by isGranted('IS_AUTHENTICATED_FULLY'): the voters of the
 * application (the RootVoter of security-bundle grants everything to a root user) could grant it to a token that
 * is not fully authenticated (remember me).
 *
 * Middleware of the transport: CORS without any other origin (the clients of the AI call from their servers), and
 * the protection against DNS rebinding with every host allowed by the transport and the same origin only. The
 * host is not checked here: the application restricts it with framework.trusted_hosts (see the recipe), without
 * which Symfony accepts any host.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class McpController
{
  /**
   * McpController constructor
   *
   * @param McpServerFactory                     $serverFactory
   * @param HttpMessageFactoryInterface          $psrHttpFactory
   * @param HttpFoundationFactoryInterface       $httpFoundationFactory
   * @param ResponseFactoryInterface             $responseFactory
   * @param StreamFactoryInterface               $streamFactory
   * @param TokenStorageInterface                $tokenStorage
   * @param AuthenticationTrustResolverInterface $trustResolver
   * @param McpTranslator                        $translator
   * @param LoggerInterface|null                 $logger
   */
  public function __construct(
    private readonly McpServerFactory $serverFactory,
    private readonly HttpMessageFactoryInterface $psrHttpFactory,
    private readonly HttpFoundationFactoryInterface $httpFoundationFactory,
    private readonly ResponseFactoryInterface $responseFactory,
    private readonly StreamFactoryInterface $streamFactory,
    private readonly TokenStorageInterface $tokenStorage,
    private readonly AuthenticationTrustResolverInterface $trustResolver,
    private readonly McpTranslator $translator,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * __invoke
   *
   * @param Request $request
   *
   * @return Response
   */
  public function __invoke(Request $request): Response
  {
    if (!$this->trustResolver->isFullFledged($this->tokenStorage->getToken()))
    {
      return new JsonResponse(Error::forInvalidRequest($this->translator->trans('mcp.errors.unauthenticated')), Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
    }

    $transport = new StreamableHttpTransport(
      $this->psrHttpFactory->createRequest($request),
      $this->responseFactory,
      $this->streamFactory,
      $this->logger,
      [
        new CorsMiddleware(),
        new DnsRebindingProtectionMiddleware(['*'], [], $this->responseFactory, $this->streamFactory),
      ],
    );

    // Not read here: a streamed answer stays streamed.
    return $this->httpFoundationFactory->createResponse($this->serverFactory->create()->run($transport), true);
  }
}
