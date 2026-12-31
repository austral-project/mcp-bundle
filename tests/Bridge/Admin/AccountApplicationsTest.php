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

namespace Austral\McpBundle\Tests\Bridge\Admin;

use Austral\AdminBundle\Event\PageRenderEvent;
use Austral\McpBundle\Bridge\Admin\Listener\AccountPageListener;
use Austral\McpBundle\EntityManager\McpAccessTokenEntityManager;
use Austral\McpBundle\EntityManager\McpOAuthAuthorizationEntityManager;
use Austral\McpBundle\OAuth\OAuthEndpoints;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthAuthorization;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Austral Account Applications Test.
 *
 * The block "Connected applications" of "my account": the OAuth authorizations of the user of the session only
 * (never a code nor a token); the user revokes his own authorizations (POST and the CSRF token): the authorization
 * stays listed as revoked and its tokens are refused; never the authorization of another user. Above the list, how
 * to connect an AI: the URL of the MCP server, read only, with its button "copy", and the steps.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccountApplicationsTest extends OAuthTestCase
{
  private const string ACCOUNT = '/austral-admin/me';

  public function testMyAccountListsMyApplicationsOnly(): void
  {
    $mine = $this->tokens($this->newClient(name: 'Claude of the editor'), 'editor');
    $other = $this->tokens($this->newClient(name: 'ChatGPT of root'), 'root');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $crawler = $this->client->request('GET', self::ACCOUNT);

    self::assertResponseIsSuccessful();
    $html = (string) $this->client->getResponse()->getContent();
    $block = $crawler->filterXPath("//section[contains(@class, 'austral-mcp-applications')]");
    self::assertCount(1, $block);
    self::assertStringContainsString('Claude of the editor', $block->text());
    self::assertStringContainsString('claude.ai', $block->text());
    self::assertStringContainsString('Read', $block->text());
    self::assertStringContainsString('Write', $block->text());
    self::assertStringNotContainsString('ChatGPT of root', $html);
    $authorization = $this->authorization('editor');
    self::assertCount(1, $crawler->filterXPath("//form[@id='austral-mcp-application-revoke-{$authorization->getId()}'][@method='post']//input[@name='_token']"));
    self::assertCount(1, $crawler->filterXPath("//button[@form='austral-mcp-application-revoke-{$authorization->getId()}'][contains(@class, 'color-tertiary')]"));
    // No form in a form, no inline script nor style
    self::assertCount(0, $crawler->filterXPath('//form//form'));
    self::assertCount(0, $block->filterXPath('descendant::*[self::script or self::style or @style]'));
    // Never a token
    foreach ([...array_values($mine), ...array_values($other)] as $value)
    {
      if (\is_string($value) && str_starts_with($value, 'austral_o'))
      {
        self::assertStringNotContainsString($value, $html);
      }
    }
  }

  public function testMyAccountGivesTheUrlOfTheMcpServerAndTheSteps(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $crawler = $this->client->request('GET', self::ACCOUNT);

    self::assertResponseIsSuccessful();
    $block = $crawler->filterXPath("//section[contains(@class, 'austral-mcp-applications')]");
    // The URL of the MCP server, read only, labelled and described, never sent with the form of the account
    $url = $block->filterXPath("descendant::input[@id='austral-mcp-server-url']");
    self::assertCount(1, $url);
    self::assertSame(self::RESOURCE, $url->attr('value'));
    self::assertNotNull($url->attr('readonly'));
    self::assertSame('', (string) $url->attr('name'));
    self::assertSame('austral-mcp-server-url-helper', $url->attr('aria-describedby'));
    self::assertCount(1, $block->filterXPath("descendant::label[@for='austral-mcp-server-url']"));
    self::assertStringContainsString('URL of the MCP server', $block->filterXPath("descendant::label[@for='austral-mcp-server-url']")->text());
    self::assertCount(1, $block->filterXPath("descendant::*[@id='austral-mcp-server-url-helper']"));
    // Its button "copy": the component Clipboard of design-bundle, as the token and the command of Claude Code
    $copy = $block->filterXPath("descendant::button[@type='button'][@data-clipboard]");
    self::assertCount(1, $copy);
    self::assertSame(self::RESOURCE, $copy->attr('data-clipboard-value'));
    self::assertSame('Copied', $copy->attr('data-clipboard-message'));
    self::assertStringContainsString('Copy the URL', $copy->text());
    // The generic steps, before the help and the list
    self::assertStringContainsString('Connect an AI', $block->text());
    $steps = $block->filterXPath("descendant::li[contains(@class, 'austral-mcp-applications-steps')]/ol/li");
    self::assertCount(3, $steps);
    self::assertStringContainsString('add a custom MCP connector', $steps->eq(0)->text());
    self::assertStringContainsString('Paste the URL of the MCP server', $steps->eq(1)->text());
    self::assertStringContainsString('read-only', $steps->eq(2)->text());
    self::assertStringContainsString('personal access token', $block->text());
    $html = (string) $block->html();
    self::assertLessThan(strpos($html, 'austral-mcp-applications-help'), strpos($html, 'austral-mcp-server-url'));
    self::assertLessThan(strpos($html, 'austral-mcp-applications-list'), strpos($html, 'austral-mcp-applications-help'));
    self::assertCount(0, $block->filterXPath('descendant::*[self::script or self::style or @style]'));
  }

  public function testWithoutTheRouteOfTheServerTheBlockHasNoUrl(): void
  {
    $user = $this->findUser('editor');
    $tokenStorage = new TokenStorage();
    $tokenStorage->setToken(new UsernamePasswordToken($user, 'austral_admin', $user->getRoles()));
    $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
    $urlGenerator->method('generate')->willThrowException(new RouteNotFoundException('No route "austral_mcp".'));
    $listener = new AccountPageListener($tokenStorage, $this->service(McpAccessTokenEntityManager::class), $this->service(McpOAuthAuthorizationEntityManager::class), new OAuthEndpoints($urlGenerator, true));
    $event = new PageRenderEvent(Request::create(self::ACCOUNT), AccountPageListener::PAGE, 'account.html.twig', []);

    $listener->onPageRender($event);

    $vars = $event->getVars()[AccountPageListener::VARIABLE];
    self::assertIsArray($vars);
    self::assertNull($vars['server_url']);
    self::assertSame([], $vars['applications']);
    self::assertSame(AccountPageListener::TEMPLATE, $event->getTemplate());
  }

  public function testIRevokeMyApplication(): void
  {
    $tokens = $this->tokens($this->newClient(), 'editor');
    self::assertIsString($tokens['access_token']);
    self::assertIsString($tokens['refresh_token']);
    $authorization = $this->authorization('editor');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', $this->revokeUrl($authorization), ['_token' => $this->csrfToken()]);

    self::assertResponseRedirects(self::ACCOUNT, 303);
    self::assertNotNull($this->authorization('editor')->getRevokedAt());
    foreach ($this->oauthTokens() as $token)
    {
      self::assertNotNull($token->getRevokedAt());
    }
    self::assertSame(401, $this->mcp($tokens['access_token'], 'tools/list')[0]);
    self::assertSame('invalid_grant', $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $this->authorization('editor')->getClient()->getClientId()])[1]['error']);
    // Still listed, as revoked, without button
    $crawler = $this->client->request('GET', self::ACCOUNT);
    self::assertStringContainsString('The access of the application is revoked.', (string) $this->client->getResponse()->getContent());
    self::assertCount(1, $crawler->filterXPath("//div[contains(@class, 'austral-mcp-application--revoked')]"));
    self::assertCount(0, $crawler->filterXPath("//form[starts-with(@id, 'austral-mcp-application-revoke-')]"));
  }

  public function testIDoNotRevokeTheApplicationOfAnotherUser(): void
  {
    $this->tokens($this->newClient(), 'editor');
    $authorization = $this->authorization('editor');
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request('POST', $this->revokeUrl($authorization), ['_token' => $this->csrfToken()]);

    self::assertResponseStatusCodeSame(404);
    self::assertNull($this->authorization('editor')->getRevokedAt());
  }

  public function testTheRevocationNeedsTheCsrfTokenAndAPost(): void
  {
    $this->tokens($this->newClient(), 'editor');
    $authorization = $this->authorization('editor');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', $this->revokeUrl($authorization));
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', $this->revokeUrl($authorization), ['_token' => 'invalid']);
    self::assertResponseStatusCodeSame(403);
    $this->client->request('GET', $this->revokeUrl($authorization));
    self::assertResponseStatusCodeSame(405);

    self::assertNull($this->authorization('editor')->getRevokedAt());
  }

  public function testAnUnknownApplication(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', '/austral-admin/me/mcp-applications/unknown/revoke', ['_token' => $this->csrfToken()]);

    self::assertResponseStatusCodeSame(404);
  }

  public function testNoApplication(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('GET', self::ACCOUNT);

    self::assertStringContainsString('No application is connected with your account.', (string) $this->client->getResponse()->getContent());
  }

  /**
   * authorization
   * The authorization of a user, as saved in the database.
   *
   * @param string $username
   *
   * @return McpOAuthAuthorization
   */
  private function authorization(string $username): McpOAuthAuthorization
  {
    foreach ($this->authorizations() as $authorization)
    {
      if ($username === $authorization->getUser()->getUsername())
      {
        return $authorization;
      }
    }
    self::fail("No authorization of {$username}.");
  }

  /**
   * revokeUrl
   *
   * @param McpOAuthAuthorization $authorization
   *
   * @return string
   */
  private function revokeUrl(McpOAuthAuthorization $authorization): string
  {
    return "/austral-admin/me/mcp-applications/{$authorization->getId()}/revoke";
  }

  /**
   * csrfToken
   * CSRF token of the admin, read from "my account".
   *
   * @return string
   */
  private function csrfToken(): string
  {
    $crawler = $this->client->request('GET', self::ACCOUNT);
    $meta = $crawler->filterXPath("//meta[@name='austral-admin-csrf-token']");
    self::assertCount(1, $meta);

    return (string) $meta->attr('content');
  }
}
