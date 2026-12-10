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

use Austral\McpBundle\OAuth\Scope;
use Austral\McpBundle\Security\McpAuthenticationEntryPoint;
use Austral\McpBundle\Server\McpServerFactory;
use Austral\McpBundle\Tool\ToolRegistry;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PsrHttpMessage\HttpFoundationFactoryInterface;
use Symfony\Bridge\PsrHttpMessage\HttpMessageFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\AuthenticationTrustResolverInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Austral Mcp Controller.
 *
 * The endpoint of the MCP server (route austral_mcp, at austral_mcp.path: /mcp by default), Streamable HTTP
 * transport of mcp/sdk: the Symfony request is converted to PSR-7, served by the server of the request and the PSR-7
 * response converted back without reading its body (a streamed answer stays streamed). The user is authenticated by the firewall of the
 * application (access token, see the recipe), before this controller; as a defense in depth, a request without a
 * user fully authenticated is refused here too (401, JSON-RPC error, with the challenge of the entry point of the
 * firewall: the URL of the protected resource metadata when OAuth is available), whatever the configuration of
 * security.yaml. The token is checked by the trust resolver, not by isGranted('IS_AUTHENTICATED_FULLY'): the voters
 * of the application (the RootVoter of security-bundle grants everything to a root user) could grant it to a token
 * that is not fully authenticated (remember me).
 *
 * Scopes: a call of a tool ("tools/call") that needs a scope the token of the request has not (an OAuth token with
 * mcp:read only, for a tool that changes the content) is refused before the server runs, with a 403
 * insufficient_scope that gives the scope needed (MCP: step-up authorization). The ToolRegistry does not give such
 * a tool either (it is not listed, its call is an unknown tool).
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
   * @param ToolRegistry                         $tools
   * @param McpAuthenticationEntryPoint          $responses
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
    private readonly ToolRegistry $tools,
    private readonly McpAuthenticationEntryPoint $responses,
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
      return $this->responses->unauthorized($request);
    }
    if (null !== ($refusal = $this->checkScope($request)))
    {
      return $refusal;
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

  /**
   * checkScope
   * The call of a tool that needs a scope the request has not is refused (403 insufficient_scope).
   *
   * @param Request $request
   *
   * @return Response|null Null when the request is not such a call
   */
  private function checkScope(Request $request): ?Response
  {
    $granted = Scope::fromRequest($request);
    if (null === $granted || !$request->isMethod('POST'))
    {
      return null;
    }
    try
    {
      $message = json_decode($request->getContent(), true, 64, \JSON_THROW_ON_ERROR);
    }
    catch (\JsonException)
    {
      return null;
    }
    $name = \is_array($message) && 'tools/call' === ($message['method'] ?? null) && \is_array($message['params'] ?? null) ? ($message['params']['name'] ?? null) : null;
    $scope = \is_string($name) ? $this->tools->requiredScope($name) : null;
    if (null === $scope || Scope::grants($granted, $scope))
    {
      return null;
    }
    $id = $message['id'] ?? null;

    return $this->responses->insufficientScope($request, $scope, \is_string($id) || \is_int($id) ? $id : null);
  }
}
