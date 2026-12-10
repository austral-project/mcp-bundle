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

namespace Austral\McpBundle\Tests\Fixtures;

use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthAuthorization;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthCode;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthToken;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral OAuth Test Case.
 *
 * The test application with OAuth enabled (austral_mcp.oauth.enabled), as a client of the AI uses it on
 * http://localhost (a loopback host: OAuth is available without HTTPS): registration of a client, consent of an
 * admin user (the firewall of the admin), token endpoint and calls of the MCP server.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class OAuthTestCase extends McpTestCase
{
  /**
   * Redirect URI of claude.ai.
   */
  public const string REDIRECT_URI = 'https://claude.ai/api/mcp/auth_callback';

  /**
   * URL of the MCP server of the tests (the resource, the audience of the tokens).
   */
  public const string RESOURCE = 'http://localhost/mcp';

  /**
   * Issuer of the authorization server of the tests.
   */
  public const string ISSUER = 'http://localhost';

  public const string AUTHORIZE = '/austral-admin/mcp/authorize';

  public const string TOKEN = '/mcp/oauth/token';

  /**
   * createKernel
   *
   * @param array<string, mixed> $options
   *
   * @return KernelInterface
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new McpKernel('test', false, static::mcpModules(), true, static::configuredMcpPath(), static::mcpConfig(), static::adminConfig());
  }

  /**
   * mcpConfig
   * Other options of "austral_mcp" of the test application (host), none by default.
   *
   * @return array<string, mixed>
   */
  protected static function mcpConfig(): array
  {
    return [];
  }

  /**
   * adminConfig
   * Other options of "austral_admin" of the test application (host, path), none by default.
   *
   * @return array<string, mixed>
   */
  protected static function adminConfig(): array
  {
    return [];
  }

  /**
   * authorizeUrl
   * URL of the consent (the authorization endpoint) of the test application.
   *
   * @return string
   */
  protected static function authorizeUrl(): string
  {
    return self::AUTHORIZE;
  }

  /**
   * configuredMcpPath
   * Configuration "austral_mcp.path" of the test application, not configured by default.
   *
   * @return string|null
   */
  protected static function configuredMcpPath(): ?string
  {
    return null;
  }

  /**
   * mcpPath
   * Path of the MCP server of the test application.
   *
   * @return string
   */
  protected static function mcpPath(): string
  {
    return static::configuredMcpPath() ?? '/mcp';
  }

  /**
   * resource
   * URL of the MCP server of the test application (the resource, the audience of the tokens).
   *
   * @return string
   */
  protected static function resource(): string
  {
    return self::ISSUER.static::mcpPath();
  }

  /**
   * register
   * POST of the registration endpoint.
   *
   * @param array<string, mixed>|string $metadata    JSON object, or the body itself
   * @param string                      $contentType
   *
   * @return array{int, array<string, mixed>} Status and body decoded
   */
  protected function register(array|string $metadata, string $contentType = 'application/json'): array
  {
    $this->client->request('POST', static::mcpPath().'/oauth/register', [], [], ['CONTENT_TYPE' => $contentType], \is_string($metadata) ? $metadata : (string) json_encode($metadata));

    return $this->decoded();
  }

  /**
   * newClient
   * A client registered by the registration endpoint.
   *
   * @param list<string> $redirectUris
   * @param string|null  $name
   *
   * @return string Its client_id
   */
  protected function newClient(array $redirectUris = [self::REDIRECT_URI], ?string $name = 'Claude'): string
  {
    [$status, $body] = $this->register(['redirect_uris' => $redirectUris, 'client_name' => $name, 'grant_types' => ['authorization_code', 'refresh_token'], 'token_endpoint_auth_method' => 'none']);
    self::assertSame(201, $status);
    self::assertIsString($body['client_id']);

    return $body['client_id'];
  }

  /**
   * pkce
   *
   * @return array{string, string} The verifier and its challenge (S256)
   */
  protected static function pkce(): array
  {
    $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

    return [$verifier, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
  }

  /**
   * authorizeParameters
   *
   * @param string               $clientId
   * @param string               $challenge
   * @param array<string, mixed> $overrides A null value removes the parameter
   *
   * @return array<string, string>
   */
  protected static function authorizeParameters(string $clientId, string $challenge, array $overrides = []): array
  {
    $parameters = array_merge([
      'response_type' => 'code',
      'client_id' => $clientId,
      'redirect_uri' => self::REDIRECT_URI,
      'code_challenge' => $challenge,
      'code_challenge_method' => 'S256',
      'scope' => 'mcp:read mcp:write offline_access',
      'resource' => static::resource(),
      'state' => 'the-state-of-the-client',
    ], $overrides);

    /** @var array<string, string> $filtered */
    $filtered = array_filter($parameters, static fn (mixed $value): bool => null !== $value);

    return $filtered;
  }

  /**
   * consent
   * The user opens the page of the consent (he is logged in the admin) and sends its form.
   *
   * @param array<string, string> $parameters
   * @param bool                  $allow
   * @param bool                  $write      The checkbox of the writing is checked
   *
   * @return string The URL where the client is sent
   */
  protected function consent(array $parameters, bool $allow = true, bool $write = true): string
  {
    $crawler = $this->client->request('GET', static::authorizeUrl().'?'.http_build_query($parameters));
    self::assertResponseIsSuccessful();
    $form = $crawler->filterXPath("//form[@id='austral-mcp-oauth-authorize']");
    self::assertCount(1, $form);
    $fields = [];
    foreach ($form->filterXPath("descendant::input[@type='hidden']") as $input)
    {
      self::assertInstanceOf(\DOMElement::class, $input);
      $fields[$input->getAttribute('name')] = $input->getAttribute('value');
    }
    $fields['decision'] = $allow ? 'allow' : 'deny';
    if ($write)
    {
      $fields['grant_write'] = '1';
    }
    $this->client->request('POST', static::authorizeUrl(), $fields);
    self::assertResponseStatusCodeSame(303);

    return (string) $this->client->getResponse()->headers->get('Location');
  }

  /**
   * authorizationCode
   * A code given by the user to a client.
   *
   * @param string               $clientId
   * @param string               $username
   * @param bool                 $write
   * @param array<string, mixed> $overrides Parameters of the authorization request
   *
   * @return array{string, string} The code and the verifier of its challenge
   */
  protected function authorizationCode(string $clientId, string $username = 'root', bool $write = true, array $overrides = []): array
  {
    [$verifier, $challenge] = self::pkce();
    $this->client->loginUser($this->findUser($username), 'austral_admin');
    $query = self::query($this->consent(self::authorizeParameters($clientId, $challenge, $overrides), true, $write));
    self::assertIsString($query['code'] ?? null, 'No code in the redirection.');

    return [$query['code'], $verifier];
  }

  /**
   * tokenRequest
   * POST of the token endpoint (a form).
   *
   * @param array<string, string> $parameters
   * @param string|null           $path       The token or the revocation endpoint, the token endpoint by default
   *
   * @return array{int, array<string, mixed>}
   */
  protected function tokenRequest(array $parameters, ?string $path = null): array
  {
    $this->client->request('POST', $path ?? static::mcpPath().'/oauth/token', $parameters);

    return $this->decoded();
  }

  /**
   * tokens
   * The tokens of a client, after the consent of a user and the exchange of the code.
   *
   * @param string $clientId
   * @param string $username
   * @param bool   $write
   *
   * @return array<string, mixed> The token response
   */
  protected function tokens(string $clientId, string $username = 'root', bool $write = true): array
  {
    [$code, $verifier] = $this->authorizationCode($clientId, $username, $write);
    [$status, $body] = $this->tokenRequest([
      'grant_type' => 'authorization_code',
      'code' => $code,
      'redirect_uri' => self::REDIRECT_URI,
      'client_id' => $clientId,
      'code_verifier' => $verifier,
      'resource' => static::resource(),
    ]);
    self::assertSame(200, $status, (string) json_encode($body));

    return $body;
  }

  /**
   * mcp
   * A JSON-RPC request to the MCP server, with a bearer token.
   *
   * @param string|null          $token
   * @param string               $method
   * @param array<string, mixed> $params
   *
   * @return array{int, array<string, mixed>, string|null} Status, body decoded and header WWW-Authenticate
   */
  protected function mcp(?string $token, string $method, array $params = []): array
  {
    $server = [
      'CONTENT_TYPE' => 'application/json',
      'HTTP_ACCEPT' => 'application/json, text/event-stream',
      'HTTP_MCP_PROTOCOL_VERSION' => '2025-06-18',
    ];
    if (null !== $token)
    {
      $server['HTTP_AUTHORIZATION'] = "Bearer {$token}";
    }
    $payload = ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method] + ([] !== $params ? ['params' => $params] : []);
    $this->client->request('POST', static::mcpPath(), [], [], $server, (string) json_encode($payload));
    $response = $this->client->getInternalResponse();
    // kernel.reset between two requests, as a long-running server does
    $resetter = static::getContainer()->get('services_resetter');
    self::assertInstanceOf(ResetInterface::class, $resetter);
    $resetter->reset();
    $decoded = json_decode($response->getContent(), true);

    return [$response->getStatusCode(), \is_array($decoded) ? $decoded : [], $response->getHeader('WWW-Authenticate')];
  }

  /**
   * toolNames
   * Names of the tools of tools/list.
   *
   * @param string $token
   *
   * @return list<string>
   */
  protected function toolNames(string $token): array
  {
    [$status, $body] = $this->mcp($token, 'tools/list');
    self::assertSame(200, $status);
    self::assertIsArray($body['result']['tools'] ?? null);

    return array_values(array_map(static fn (mixed $tool): string => \is_array($tool) && \is_string($tool['name'] ?? null) ? $tool['name'] : '', $body['result']['tools']));
  }

  /**
   * query
   * Parameters of the query of an URL.
   *
   * @param string $url
   *
   * @return array<array-key, mixed>
   */
  protected static function query(string $url): array
  {
    parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

    return $query;
  }

  /**
   * authorizations
   * The authorizations as saved in the database.
   *
   * @return list<McpOAuthAuthorization>
   */
  protected function authorizations(): array
  {
    $this->doctrine()->clear();

    return $this->doctrine()->getRepository(McpOAuthAuthorization::class)->findAll();
  }

  /**
   * oauthTokens
   * The tokens as saved in the database.
   *
   * @return list<McpOAuthToken>
   */
  protected function oauthTokens(): array
  {
    $this->doctrine()->clear();

    return $this->doctrine()->getRepository(McpOAuthToken::class)->findAll();
  }

  /**
   * codes
   * The codes as saved in the database.
   *
   * @return list<McpOAuthCode>
   */
  protected function codes(): array
  {
    $this->doctrine()->clear();

    return $this->doctrine()->getRepository(McpOAuthCode::class)->findAll();
  }

  /**
   * decoded
   * Status and JSON body of the last response.
   *
   * @return array{int, array<string, mixed>}
   */
  private function decoded(): array
  {
    $response = $this->client->getResponse();
    $decoded = json_decode((string) $response->getContent(), true);

    return [$response->getStatusCode(), \is_array($decoded) ? $decoded : []];
  }
}
