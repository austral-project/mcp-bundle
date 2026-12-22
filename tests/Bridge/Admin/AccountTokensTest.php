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

use Austral\McpBundle\Security\AccessTokenGenerator;
use Austral\McpBundle\Security\AccessTokenIssuer;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Austral Account Tokens Test.
 *
 * The block "MCP tokens" of "my account": the list shows the tokens of the user of the session only, never a token
 * nor its hash; a token is created with POST and the CSRF token, shown once in the response of the POST (not kept
 * by the browser, nor in the session or a flash message), only its hash is stored and it belongs to the user; the
 * user revokes his own tokens only.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccountTokensTest extends McpTestCase
{
  private const string ACCOUNT = '/austral-admin/me';

  private const string CREATE = '/austral-admin/me/mcp-tokens';

  public function testMyAccountListsMyTokensOnly(): void
  {
    [$mine, $mineEntity] = $this->accessToken('editor', name: 'Claude of the editor');
    [, $revoked] = $this->accessToken('editor', revokedAt: '-1 day', name: 'Old Mistral');
    [$other, $otherEntity] = $this->accessToken('root', name: 'Claude of root');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $crawler = $this->client->request('GET', self::ACCOUNT);

    self::assertResponseIsSuccessful();
    $html = (string) $this->client->getResponse()->getContent();
    $block = $crawler->filterXPath('//section['.self::hasClass('austral-mcp-tokens').']');
    self::assertCount(1, $block);
    self::assertCount(2, $block->filterXPath('descendant-or-self::div['.self::hasClass('austral-mcp-token').']'));
    self::assertStringContainsString('Claude of the editor', $block->text());
    self::assertStringContainsString('Old Mistral', $block->text());
    self::assertStringContainsString($mineEntity->getTokenPrefix().'…', $block->text());
    self::assertStringNotContainsString('Claude of root', $html);
    // The name and the state in the header of the card, the rest in its closed body
    $card = $crawler->filterXPath("//*[@id='austral-mcp-token-{$mineEntity->getId()}'][@data-collapse]");
    self::assertCount(1, $card);
    self::assertCount(1, $card->filterXPath("descendant::button[@type='button'][@aria-expanded='false'][@aria-controls='austral-mcp-token-{$mineEntity->getId()}-body']"));
    $body = $crawler->filterXPath("//*[@id='austral-mcp-token-{$mineEntity->getId()}-body']");
    self::assertStringContainsString($mineEntity->getTokenPrefix().'…', $body->text());
    foreach (['Claude of the editor', 'Active'] as $text)
    {
      self::assertStringContainsString($text, $card->text());
      self::assertStringNotContainsString($text, $body->text());
    }
    // A revocation form for the active token only, none for the revoked one nor for the token of another user
    self::assertCount(1, $crawler->filterXPath("//form[@id='austral-mcp-token-revoke-{$mineEntity->getId()}'][@method='post']//input[@name='_token']"));
    self::assertCount(0, $crawler->filterXPath("//form[@id='austral-mcp-token-revoke-{$revoked->getId()}']"));
    self::assertCount(0, $crawler->filterXPath("//form[@id='austral-mcp-token-revoke-{$otherEntity->getId()}']"));
    self::assertCount(1, $crawler->filterXPath('//div['.self::hasClass('austral-mcp-token--revoked').']'));
    // Never a token nor its hash
    foreach ([$mine, $other, $mineEntity->getTokenHash(), $revoked->getTokenHash(), $otherEntity->getTokenHash()] as $secret)
    {
      self::assertStringNotContainsString($secret, $html);
    }
  }

  public function testTheFormsOfTheBlockAreOutsideOfTheFormOfTheAccount(): void
  {
    $this->accessToken('editor');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $crawler = $this->client->request('GET', self::ACCOUNT);

    self::assertResponseIsSuccessful();
    // The form of the account is still there, and no form is in another form
    self::assertCount(1, $crawler->filterXPath("//form[@id='austral-admin-form']"));
    self::assertCount(1, $crawler->filterXPath("//form[@id='austral-admin-form']//div[@id='form']/section[contains(concat(' ', normalize-space(@class), ' '), ' austral-mcp-tokens ')]"), 'The block with the fieldsets of the account (block form_fieldsets).');
    self::assertCount(1, $crawler->filterXPath("//form[@id='austral-admin-form']/following-sibling::form[@id='austral-mcp-token-create']"), 'The forms of the tokens after the form of the account (block form_after).');
    self::assertCount(0, $crawler->filterXPath('//form//form'));
    $create = $crawler->filterXPath("//form[@id='austral-mcp-token-create']");
    self::assertCount(1, $create);
    self::assertSame('post', $create->attr('method'));
    self::assertSame(self::CREATE, $create->attr('action'));
    self::assertCount(1, $create->filterXPath("descendant-or-self::input[@name='_token']"));
    // The fields and the buttons of the block belong to the forms of the block
    self::assertCount(1, $crawler->filterXPath("//input[@name='name'][@form='austral-mcp-token-create'][@maxlength='100'][@required]"));
    self::assertCount(1, $crawler->filterXPath("//input[@name='days'][@form='austral-mcp-token-create'][@max='".AccessTokenIssuer::MAX_DAYS."'][@value='".AccessTokenIssuer::DEFAULT_DAYS."']"));
    self::assertCount(1, $crawler->filterXPath("//button[@type='submit'][@form='austral-mcp-token-create']"));
    // The buttons - / + of the days: labels translated by design-bundle (form.number.*), linked to the input
    foreach (['subtract', 'add'] as $button)
    {
      $element = $crawler->filterXPath("//button[@data-number-{$button}][@aria-controls='austral-mcp-token-days']");
      self::assertCount(1, $element, "The button {$button} of the days.");
      self::assertNotSame('', (string) $element->attr('title'));
      self::assertStringNotContainsString('form.number.', (string) $element->attr('title'), 'A translated label, not its key.');
    }
    self::assertCount(1, $crawler->filterXPath("//button[@type='submit'][starts-with(@form, 'austral-mcp-token-revoke-')][".self::hasClass('color-tertiary').']'));
    // No inline script nor style in the block
    self::assertCount(0, $crawler->filterXPath('//section['.self::hasClass('austral-mcp-tokens').']//*[self::script or self::style or @style]'));
  }

  public function testATokenIsCreatedAndShownOnce(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');
    $csrf = $this->csrfToken();

    $crawler = $this->client->request('POST', self::CREATE, ['_token' => $csrf, 'name' => '  Claude Code  ', 'days' => '30']);

    // The response of the POST itself, not a redirection to a page that would read the token from the session
    self::assertResponseStatusCodeSame(200);
    $response = $this->client->getResponse();
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    $html = (string) $response->getContent();
    self::assertSame(1, preg_match('/austral_mcp_[0-9a-f]{64}/', $html, $match));
    $token = $match[0];
    self::assertSame($token, trim($crawler->filterXPath('//pre['.self::hasClass('austral-mcp-token-value').']')->text()));
    self::assertStringContainsString('claude mcp add --transport http localhost http://localhost/mcp --header "Authorization: Bearer '.$token.'"', $crawler->filterXPath('//pre['.self::hasClass('austral-mcp-token-command').']')->text());
    self::assertCount(1, $crawler->filterXPath("//*[@data-clipboard][@data-clipboard-value='{$token}']"));

    // Only the hash is stored, the token belongs to the user of the session
    $tokens = $this->tokens();
    self::assertCount(1, $tokens);
    $entity = $tokens[0];
    self::assertSame('Claude Code', $entity->getName());
    self::assertSame('editor', $entity->getUser()->getUserIdentifier());
    self::assertSame(new AccessTokenGenerator()->hash($token), $entity->getTokenHash());
    self::assertSame(substr($token, 0, AccessTokenGenerator::DISPLAY_LENGTH), $entity->getTokenPrefix());
    self::assertSame(30 * 86400, $entity->getExpiresAt()->getTimestamp() - $entity->getCreatedAt()->getTimestamp());
    self::assertNull($entity->getRevokedAt());

    // Neither in the session (no flash message) nor on the next page
    $session = $this->client->getRequest()->getSession();
    self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
    self::assertStringNotContainsString($token, serialize($session->all()));
    self::assertStringNotContainsString($token, serialize($session->getFlashBag()->peekAll()));
    $this->client->request('GET', self::ACCOUNT);
    self::assertResponseIsSuccessful();
    $account = (string) $this->client->getResponse()->getContent();
    self::assertStringNotContainsString($token, $account);
    self::assertStringContainsString('Claude Code', $account);
  }

  public function testACreationWithoutTheCsrfTokenIsRefused(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', self::CREATE, ['name' => 'Claude', 'days' => '30']);
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', self::CREATE, ['_token' => 'invalid', 'name' => 'Claude', 'days' => '30']);
    self::assertResponseStatusCodeSame(403);

    self::assertSame([], $this->tokens());
  }

  public function testACreationIsAPost(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('GET', self::CREATE);

    self::assertResponseStatusCodeSame(405);
    self::assertSame([], $this->tokens());
  }

  public function testAnAnonymousUserCreatesNothing(): void
  {
    $this->client->request('POST', self::CREATE, ['_token' => 'invalid', 'name' => 'Claude', 'days' => '30']);

    // The firewall of the admin sends him to the login page
    self::assertResponseRedirects();
    self::assertStringContainsString('/austral-admin/login', (string) $this->client->getResponse()->headers->get('Location'));
    self::assertSame([], $this->tokens());
  }

  /**
   * invalidValues
   *
   * @return iterable<string, array{array<string, string>, string}>
   */
  public static function invalidValues(): iterable
  {
    yield 'no name' => [['name' => '   ', 'days' => '30'], 'its name is required'];
    yield 'name too long' => [['name' => str_repeat('a', AccessTokenIssuer::NAME_MAX_LENGTH + 1), 'days' => '30'], 'its name is required'];
    yield 'no day' => [['name' => 'Claude', 'days' => '0'], 'its duration is not valid'];
    yield 'more than the maximum' => [['name' => 'Claude', 'days' => (string) (AccessTokenIssuer::MAX_DAYS + 1)], 'its duration is not valid'];
    yield 'not a number' => [['name' => 'Claude', 'days' => '30d'], 'its duration is not valid'];
    yield 'negative' => [['name' => 'Claude', 'days' => '-5'], 'its duration is not valid'];
  }

  /**
   * @param array<string, string> $values
   */
  #[DataProvider('invalidValues')]
  public function testTheValuesAreChecked(array $values, string $message): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', self::CREATE, ['_token' => $this->csrfToken()] + $values);

    self::assertResponseRedirects(self::ACCOUNT, 303);
    self::assertSame([], $this->tokens());
    $this->client->followRedirect();
    self::assertStringContainsString($message, (string) $this->client->getResponse()->getContent());
  }

  public function testTheMaximumIsAccepted(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', self::CREATE, ['_token' => $this->csrfToken(), 'name' => 'Claude', 'days' => (string) AccessTokenIssuer::MAX_DAYS]);

    self::assertResponseStatusCodeSame(200);
    self::assertCount(1, $this->tokens());
  }

  public function testIRevokeMyToken(): void
  {
    [, $token] = $this->accessToken('editor');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', $this->revokeUrl($token), ['_token' => $this->csrfToken()]);

    self::assertResponseRedirects(self::ACCOUNT, 303);
    self::assertNotNull($this->token($token)->getRevokedAt());
    $this->client->followRedirect();
    self::assertStringContainsString('The MCP token is revoked.', (string) $this->client->getResponse()->getContent());
  }

  public function testIDoNotRevokeTheTokenOfAnotherUser(): void
  {
    [, $token] = $this->accessToken('editor');
    // root has every right on the admin: still not on the tokens of another user here
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request('POST', $this->revokeUrl($token), ['_token' => $this->csrfToken()]);

    self::assertResponseStatusCodeSame(404);
    self::assertCount(1, $this->tokens());
    self::assertNull($this->token($token)->getRevokedAt());
  }

  public function testAnUnknownToken(): void
  {
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', '/austral-admin/me/mcp-tokens/unknown/revoke', ['_token' => $this->csrfToken()]);

    self::assertResponseStatusCodeSame(404);
  }

  public function testARevocationWithoutTheCsrfTokenIsRefused(): void
  {
    [, $token] = $this->accessToken('editor');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $this->client->request('POST', $this->revokeUrl($token));
    self::assertResponseStatusCodeSame(403);
    $this->client->request('GET', $this->revokeUrl($token));
    self::assertResponseStatusCodeSame(405);

    self::assertNull($this->token($token)->getRevokedAt());
  }

  public function testIDeleteMyRevokedToken(): void
  {
    [, $token] = $this->accessToken('editor', revokedAt: '-1 day');
    [, $active] = $this->accessToken('editor', name: 'Active');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $crawler = $this->client->request('GET', self::ACCOUNT);
    self::assertCount(1, $crawler->filterXPath("//button[@type='submit'][@form='austral-mcp-token-delete-{$token->getId()}']"));
    self::assertCount(0, $crawler->filterXPath("//form[@id='austral-mcp-token-delete-{$active->getId()}']"), 'An active token is revoked first.');
    $form = $crawler->filterXPath("//form[@id='austral-mcp-token-delete-{$token->getId()}'][@data-confirm]");
    self::assertSame($this->deleteUrl($token), $form->attr('action'));
    $this->client->submit($form->form());

    self::assertResponseRedirects(self::ACCOUNT, 303);
    self::assertCount(1, $this->tokens());
    self::assertNull($this->token($active)->getRevokedAt());
    $this->client->followRedirect();
    self::assertStringContainsString('The MCP token is deleted.', (string) $this->client->getResponse()->getContent());
  }

  public function testOnlyMyRevokedTokensAreDeleted(): void
  {
    [, $other] = $this->accessToken('editor', revokedAt: '-1 day');
    [, $active] = $this->accessToken('root');
    [, $revoked] = $this->accessToken('root', revokedAt: '-1 day');
    $this->client->loginUser($this->findUser('root'), 'austral_admin');
    $csrf = $this->csrfToken();

    foreach ([$other, $active] as $token)
    {
      $this->client->request('POST', $this->deleteUrl($token), ['_token' => $csrf]);
      self::assertResponseStatusCodeSame(404);
    }
    $this->client->request('POST', $this->deleteUrl($revoked));
    self::assertResponseStatusCodeSame(403);
    $this->client->request('GET', $this->deleteUrl($revoked));
    self::assertResponseStatusCodeSame(405);

    self::assertCount(3, $this->tokens());
  }

  /**
   * deleteUrl
   *
   * @param McpAccessToken $token
   *
   * @return string
   */
  private function deleteUrl(McpAccessToken $token): string
  {
    return "/austral-admin/me/mcp-tokens/{$token->getId()}/delete";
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

  /**
   * hasClass
   * XPath condition: the element has the class (symfony/css-selector is not needed).
   *
   * @param string $class
   *
   * @return string
   */
  private static function hasClass(string $class): string
  {
    return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
  }

  /**
   * revokeUrl
   *
   * @param McpAccessToken $token
   *
   * @return string
   */
  private function revokeUrl(McpAccessToken $token): string
  {
    return "/austral-admin/me/mcp-tokens/{$token->getId()}/revoke";
  }

  /**
   * token
   * The token as saved in the database.
   *
   * @param McpAccessToken $token
   *
   * @return McpAccessToken
   */
  private function token(McpAccessToken $token): McpAccessToken
  {
    $id = $token->getId();
    $this->doctrine()->clear();
    $fresh = $this->doctrine()->find(McpAccessToken::class, $id);
    self::assertInstanceOf(McpAccessToken::class, $fresh);

    return $fresh;
  }

  /**
   * tokens
   * The tokens as saved in the database.
   *
   * @return list<McpAccessToken>
   */
  private function tokens(): array
  {
    $this->doctrine()->clear();

    return $this->doctrine()->getRepository(McpAccessToken::class)->findAll();
  }
}
