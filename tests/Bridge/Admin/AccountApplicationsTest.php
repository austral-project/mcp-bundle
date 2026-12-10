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

use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthAuthorization;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;

/**
 * Austral Account Applications Test.
 *
 * The block "Connected applications" of "my account": the OAuth authorizations of the user of the session only
 * (never a code nor a token); the user revokes his own authorizations (POST and the CSRF token): the authorization
 * stays listed as revoked and its tokens are refused; never the authorization of another user.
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
      if ($username === $authorization->getUser()->getUserIdentifier())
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
