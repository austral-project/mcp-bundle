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

namespace Austral\McpBundle\Tests\OAuth;

use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Authentication\Token\RememberMeToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Austral Authorize Test.
 *
 * The authorization endpoint under the path of the admin: a user not logged in goes to the login of the admin; the
 * page of the consent shows the application, the host of its redirect URI and the scopes, with the components of the
 * design system (a card, labels and values read only, a row by scope, notifications); the consent is a POST with
 * the CSRF token; the answer goes to the redirect URI with the code (or the error), the state and the issuer. An
 * unknown client or a redirect URI that is not registered exactly is shown to the user, never sent to an untrusted
 * URI. PKCE S256 only. The user may grant the reading only.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AuthorizeTest extends OAuthTestCase
{
  public function testAUserNotLoggedInGoesToTheLoginOfTheAdmin(): void
  {
    [, $challenge] = self::pkce();

    $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($this->newClient(), $challenge)));

    self::assertResponseRedirects();
    self::assertStringEndsWith('/austral-admin/login', (string) $this->client->getResponse()->headers->get('Location'));
    self::assertSame([], $this->authorizations());
  }

  public function testAUserWithoutTheAccessToTheAdminIsRefused(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->user('member', 'user'), 'austral_admin');

    $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge)));

    self::assertResponseStatusCodeSame(403);
  }

  public function testTheConsentShowsTheApplicationTheHostAndTheScopes(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient(name: 'Claude <b>bold</b>');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $crawler = $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge)));

    self::assertResponseIsSuccessful();
    $response = $this->client->getResponse();
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    self::assertSame('DENY', $response->headers->get('X-Frame-Options'));
    self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    $page = $crawler->filterXPath("//section[contains(@class, 'austral-mcp-oauth-authorize')]");
    self::assertCount(1, $page);
    $text = $page->text();
    // The name given by the client, escaped
    self::assertStringContainsString('Claude <b>bold</b>', $text);
    self::assertCount(0, $page->filterXPath('descendant::b'));
    self::assertStringContainsString('claude.ai', $text);
    // The user is shown by his name, else his email, never by his identifier (his id)
    self::assertStringContainsString('editor@austral.dev', $text);
    self::assertStringNotContainsString((string) $this->findUser('editor')->getId(), $text);
    self::assertStringContainsString('List and read the content', $text);
    self::assertStringContainsString('Change the content', $text);
    self::assertCount(1, $page->filterXPath("descendant::input[@type='checkbox'][@name='grant_write'][@checked]"));
    // Not a loopback host: no warning
    self::assertCount(0, $page->filterXPath("descendant::*[contains(@class, 'austral-mcp-oauth-loopback')]"));
    self::assertCount(0, $page->filterXPath("descendant::*[contains(@class, 'notification')]"));
    // The form: POST, CSRF token, the parameters of the request
    $form = $page->filterXPath("descendant::form[@id='austral-mcp-oauth-authorize'][@method='post']");
    self::assertCount(1, $form);
    self::assertCount(1, $form->filterXPath("descendant::input[@name='_token']"));
    self::assertSame($challenge, $form->filterXPath("descendant::input[@name='code_challenge']")->attr('value'));
    self::assertCount(0, $page->filterXPath('descendant::*[self::script or self::style or @style]'));
    // Nothing saved before the consent
    self::assertSame([], $this->authorizations());
  }

  public function testTheConsentIsMadeOfTheComponentsOfTheDesignSystem(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient(name: 'Claude <b>bold</b>');
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $crawler = $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge)));

    self::assertResponseIsSuccessful();
    $page = $crawler->filterXPath("//section[contains(@class, 'austral-admin-card')][contains(@class, 'austral-mcp-oauth-authorize')]");
    self::assertCount(1, $page);
    // The question (Austral:Title h2) names the section
    self::assertSame('austral-mcp-oauth-authorize-title', $page->attr('aria-labelledby'));
    $title = $page->filterXPath("descendant::*[@id='austral-mcp-oauth-authorize-title'][contains(@class, 'title-area')]/h2");
    self::assertCount(1, $title);
    self::assertSame('Allow Claude <b>bold</b> to access the site?', trim($title->text()));

    // The application: labels and values read only, never fields; its name not verified (Austral:Status warning)
    $application = $page->filterXPath("descendant::section[contains(@class, 'austral-mcp-oauth-application')]");
    self::assertCount(1, $application);
    self::assertCount(0, $application->filterXPath('descendant::input | descendant::*[contains(@class, \'details-value-box\')]'));
    $details = $application->filterXPath("descendant::dl[contains(@class, 'austral-admin-details')]");
    self::assertSame(['Name', 'Address of the application'], $details->filterXPath('descendant::dt')->each(static fn ($node): string => trim($node->text())));
    self::assertSame('Claude <b>bold</b>', $details->filterXPath("descendant::*[contains(@class, 'austral-mcp-oauth-application-name')]")->text());
    self::assertSame('Not verified', trim($details->filterXPath("descendant::*[contains(@class, 'status-area')][contains(@class, 'status-warning')]")->text()));
    self::assertSame('claude.ai', $details->filterXPath("descendant::code[contains(@class, 'austral-mcp-oauth-redirect-host')]")->text());

    // The scopes: a fieldset and its legend, a row by scope, a checkbox and its label (for), its helper (aria-describedby)
    $fieldset = $page->filterXPath("descendant::form[@id='austral-mcp-oauth-authorize']//fieldset[contains(@class, 'austral-mcp-oauth-scopes')]");
    self::assertCount(1, $fieldset);
    self::assertSame('Rights asked for', trim($fieldset->filterXPath('descendant::legend')->text()));
    $rows = $fieldset->filterXPath("descendant::li[contains(@class, 'field-row-checkbox')]");
    self::assertCount(2, $rows);
    foreach ($rows as $row)
    {
      $row = new Crawler($row);
      // One checkbox and one picto by row, no ChoiceList (no check alone)
      self::assertCount(1, $row->filterXPath("descendant::input[@type='checkbox']"));
      self::assertCount(1, $row->filterXPath("descendant::*[contains(@class, 'check-picto')]"));
      $input = $row->filterXPath("descendant::input[@type='checkbox']");
      self::assertCount(1, $row->filterXPath(\sprintf("descendant::label[@for='%s']", $input->attr('id'))));
      self::assertCount(1, $row->filterXPath(\sprintf("descendant::*[@id='%s'][contains(@class, 'helper-content')]", $input->attr('aria-describedby'))));
    }
    self::assertCount(0, $page->filterXPath("descendant::*[contains(@class, 'field-choice-list')]"));
    // The reading: always granted, checked, disabled and not sent (no name)
    $read = $rows->eq(0);
    self::assertSame('Read', trim($read->filterXPath('descendant::label')->text()));
    self::assertStringContainsString('Always granted', $read->filterXPath("descendant::*[contains(@class, 'helper-content')]")->text());
    $readInput = $read->filterXPath("descendant::input[@type='checkbox'][@checked][@disabled]");
    self::assertCount(1, $readInput);
    self::assertSame('', (string) $readInput->attr('name'));
    // The writing: checked, may be unchecked
    $write = $rows->eq(1);
    self::assertSame('Write', trim($write->filterXPath('descendant::label')->text()));
    self::assertStringContainsString('Uncheck to give the reading only', $write->filterXPath("descendant::*[contains(@class, 'helper-content')]")->text());
    self::assertCount(1, $write->filterXPath("descendant::input[@type='checkbox'][@name='grant_write'][@value='1'][@checked][not(@disabled)]"));

    // The revocation, then "allow" (primary, first: the default button of the form) and "deny"
    self::assertStringContainsString('You can revoke this access at any time', $page->filterXPath("descendant::*[contains(@class, 'austral-mcp-oauth-revocation')]")->text());
    $buttons = $page->filterXPath("descendant::*[contains(@class, 'austral-mcp-oauth-authorize-actions')]/button[@type='submit'][@name='decision']");
    self::assertSame(['allow', 'deny'], $buttons->each(static fn ($node): string => (string) $node->attr('value')));
    self::assertStringContainsString('theme-solid', (string) $buttons->eq(0)->attr('class'));
    self::assertStringContainsString('theme-outline', (string) $buttons->eq(1)->attr('class'));
  }

  public function testALoopbackRedirectUriIsAWarning(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient(['http://localhost/callback']);
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $crawler = $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge, ['redirect_uri' => 'http://localhost:43123/callback'])));

    self::assertResponseIsSuccessful();
    $warning = $crawler->filterXPath("//*[contains(@class, 'austral-mcp-oauth-loopback')]");
    self::assertCount(1, $warning);
    // A notification "warning" of the design system, in the page (not in the stack of the flashes)
    self::assertStringContainsString('notification-warning', (string) $warning->attr('class'));
    self::assertSame('alert', $warning->attr('role'));
    self::assertNull($warning->attr('data-notification'));
    self::assertStringContainsString('any program of this computer could receive the access', $warning->text());
    self::assertSame('localhost', $crawler->filterXPath("//code[contains(@class, 'austral-mcp-oauth-redirect-host')]")->text());
  }

  public function testTheConsentGivesACodeWithTheStateAndTheIssuer(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->findUser('editor'), 'austral_admin');

    $location = $this->consent(self::authorizeParameters($clientId, $challenge));

    self::assertStringStartsWith(self::REDIRECT_URI.'?', $location);
    $query = self::query($location);
    self::assertSame(['code', 'state', 'iss'], array_keys($query));
    self::assertIsString($query['code']);
    self::assertMatchesRegularExpression('/^austral_oac_[0-9a-f]{64}$/', $query['code']);
    self::assertSame('the-state-of-the-client', $query['state']);
    self::assertSame(self::ISSUER, $query['iss']);
    $authorizations = $this->authorizations();
    self::assertCount(1, $authorizations);
    self::assertSame('editor', $authorizations[0]->getUser()->getUsername());
    self::assertSame(['mcp:read', 'mcp:write'], $authorizations[0]->getScopes());
    self::assertSame(self::RESOURCE, $authorizations[0]->getResource());
    // Only the hash of the code is stored
    $codes = $this->codes();
    self::assertCount(1, $codes);
    self::assertSame(hash('sha256', $query['code']), $codes[0]->getCodeHash());
    self::assertSame(60, $codes[0]->getExpiresAt()->getTimestamp() - $codes[0]->getCreatedAt()->getTimestamp());
  }

  public function testTheUserMayGrantTheReadingOnly(): void
  {
    $clientId = $this->newClient();

    $tokens = $this->tokens($clientId, 'root', false);

    self::assertSame('mcp:read', $tokens['scope']);
    self::assertSame(['mcp:read'], $this->authorizations()[0]->getScopes());
  }

  public function testAClientAskingForTheReadingIsNotOfferedTheWriting(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $crawler = $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge, ['scope' => 'mcp:read'])));
    self::assertCount(0, $crawler->filterXPath("//input[@name='grant_write']"));
    // Only the row of the reading
    self::assertCount(1, $crawler->filterXPath("//fieldset[contains(@class, 'austral-mcp-oauth-scopes')]//li[contains(@class, 'field-row-checkbox')]"));
    self::assertCount(1, $crawler->filterXPath("//input[@id='austral-mcp-oauth-scope-read'][@checked][@disabled]"));
    // Even with the checkbox sent
    $location = $this->consent(self::authorizeParameters($clientId, $challenge, ['scope' => 'mcp:read']), true, true);

    self::assertArrayHasKey('code', self::query($location));
    self::assertSame(['mcp:read'], $this->authorizations()[0]->getScopes());
  }

  public function testTheUserDenies(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $location = $this->consent(self::authorizeParameters($clientId, $challenge), false);

    $query = self::query($location);
    self::assertStringStartsWith(self::REDIRECT_URI.'?', $location);
    self::assertSame('access_denied', $query['error']);
    self::assertSame('the-state-of-the-client', $query['state']);
    self::assertSame(self::ISSUER, $query['iss']);
    self::assertArrayNotHasKey('code', $query);
    self::assertSame([], $this->authorizations());
  }

  public function testTheConsentNeedsTheCsrfToken(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');
    $parameters = self::authorizeParameters($clientId, $challenge);

    $this->client->request('POST', self::AUTHORIZE, $parameters + ['decision' => 'allow', 'grant_write' => '1']);
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', self::AUTHORIZE, $parameters + ['decision' => 'allow', '_token' => 'invalid']);
    self::assertResponseStatusCodeSame(403);

    self::assertSame([], $this->authorizations());
  }

  public function testARememberedUserLogsInAgain(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $root = $this->findUser('root');
    $this->client->loginUser($root, 'austral_admin');
    $this->client->getContainer()->get('event_dispatcher')->addListener('kernel.request', function () use ($root): void {
      $this->service(TokenStorageInterface::class)->setToken(new RememberMeToken($root, 'austral_admin'));
    }, -1000);

    $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge)));

    self::assertResponseRedirects();
    self::assertStringEndsWith('/austral-admin/login', (string) $this->client->getResponse()->headers->get('Location'));
  }

  /**
   * shownErrors
   * Requests whose error is shown to the user: no redirection to an URI that is not trusted.
   *
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function shownErrors(): iterable
  {
    yield 'unknown client' => [['client_id' => 'austral_ocl_unknown'], 'The application is unknown'];
    yield 'no client' => [['client_id' => null], 'The application is unknown'];
    yield 'redirect URI not registered' => [['redirect_uri' => 'https://claude.ai/other'], 'The return address of the application is not allowed'];
    yield 'redirect URI with another query' => [['redirect_uri' => self::REDIRECT_URI.'?x=1'], 'The return address of the application is not allowed'];
    yield 'redirect URI in upper case' => [['redirect_uri' => 'https://CLAUDE.ai/api/mcp/auth_callback'], 'The return address of the application is not allowed'];
    yield 'redirect URI of another host' => [['redirect_uri' => 'https://evil.example.com/callback'], 'The return address of the application is not allowed'];
    yield 'redirect URI with a port' => [['redirect_uri' => 'https://claude.ai:8443/api/mcp/auth_callback'], 'The return address of the application is not allowed'];
  }

  /**
   * @param array<string, mixed> $overrides
   */
  #[DataProvider('shownErrors')]
  public function testTheErrorsOfTheClientAreShownToTheUser(array $overrides, string $message): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $crawler = $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge, $overrides)));

    self::assertResponseStatusCodeSame(400);
    self::assertFalse($this->client->getResponse()->headers->has('Location'));
    self::assertStringContainsString($message, (string) $this->client->getResponse()->getContent());
    // A notification "error" of the design system, in the card; no form
    $error = $crawler->filterXPath("//section[contains(@class, 'austral-mcp-oauth-authorize')]//*[contains(@class, 'notification-error')][@role='alert']");
    self::assertCount(1, $error);
    self::assertStringContainsString($message, $error->text());
    self::assertCount(0, $crawler->filterXPath("//form[@id='austral-mcp-oauth-authorize']"));
  }

  public function testTheRedirectUriMayBeOmittedWhenTheClientHasOnlyOne(): void
  {
    [, $challenge] = self::pkce();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($this->newClient(), $challenge, ['redirect_uri' => null])));
    self::assertResponseIsSuccessful();

    $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($this->newClient([self::REDIRECT_URI, 'http://localhost/callback']), $challenge, ['redirect_uri' => null])));
    self::assertResponseStatusCodeSame(400);
  }

  /**
   * loopbackRedirectUris
   *
   * @return iterable<string, array{string, string, bool}>
   */
  public static function loopbackRedirectUris(): iterable
  {
    yield 'localhost without port, asked with a port' => ['http://localhost/callback', 'http://localhost:51234/callback', true];
    yield '127.0.0.1 without port, asked with a port' => ['http://127.0.0.1/callback', 'http://127.0.0.1:8080/callback', true];
    yield 'with a port, asked with another one' => ['http://localhost:3000/callback', 'http://localhost:4000/callback', true];
    yield 'another path' => ['http://localhost/callback', 'http://localhost:51234/other', false];
    yield 'another loopback host' => ['http://localhost/callback', 'http://127.0.0.1:51234/callback', false];
    yield 'HTTPS instead of HTTP' => ['http://localhost/callback', 'https://localhost:51234/callback', false];
  }

  #[DataProvider('loopbackRedirectUris')]
  public function testALoopbackRedirectUriIsComparedWithoutItsPort(string $registered, string $asked, bool $accepted): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient([$registered]);
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge, ['redirect_uri' => $asked])));

    self::assertResponseStatusCodeSame($accepted ? 200 : 400);
    if ($accepted)
    {
      // The code goes to the URI asked, with its port
      self::assertStringStartsWith($asked.'?code=', $this->consent(self::authorizeParameters($clientId, $challenge, ['redirect_uri' => $asked])));
    }
  }

  /**
   * redirectedErrors
   * Requests whose error is sent to the client, with the state and the issuer.
   *
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function redirectedErrors(): iterable
  {
    yield 'PKCE plain' => [['code_challenge_method' => 'plain'], 'invalid_request'];
    yield 'PKCE without method' => [['code_challenge_method' => null], 'invalid_request'];
    yield 'no challenge' => [['code_challenge' => null], 'invalid_request'];
    yield 'challenge too short' => [['code_challenge' => 'abc'], 'invalid_request'];
    yield 'response type token' => [['response_type' => 'token'], 'unsupported_response_type'];
    yield 'no response type' => [['response_type' => null], 'unsupported_response_type'];
    yield 'unknown scope' => [['scope' => 'mcp:read openid'], 'invalid_scope'];
    yield 'offline access only' => [['scope' => 'offline_access'], 'invalid_scope'];
    yield 'another resource' => [['resource' => 'https://evil.example.com/mcp'], 'invalid_target'];
    yield 'another path' => [['resource' => 'http://localhost/other'], 'invalid_target'];
    yield 'resource with a fragment' => [['resource' => 'http://localhost/mcp#x'], 'invalid_target'];
  }

  /**
   * @param array<string, mixed> $overrides
   */
  #[DataProvider('redirectedErrors')]
  public function testTheOtherErrorsAreSentToTheClient(array $overrides, string $error): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->client->request('GET', self::AUTHORIZE.'?'.http_build_query(self::authorizeParameters($clientId, $challenge, $overrides)));

    self::assertResponseStatusCodeSame(303);
    $location = (string) $this->client->getResponse()->headers->get('Location');
    self::assertStringStartsWith(self::REDIRECT_URI.'?', $location);
    $query = self::query($location);
    self::assertSame($error, $query['error']);
    self::assertSame('the-state-of-the-client', $query['state']);
    self::assertSame(self::ISSUER, $query['iss']);
    self::assertSame([], $this->authorizations());
  }

  public function testTheResourceIsOptionalAndCaseInsensitiveOnItsHost(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $this->consent(self::authorizeParameters($clientId, $challenge, ['resource' => null]));
    $this->consent(self::authorizeParameters($clientId, $challenge, ['resource' => 'HTTP://LOCALHOST/mcp']));

    $authorizations = $this->authorizations();
    self::assertCount(2, $authorizations);
    foreach ($authorizations as $authorization)
    {
      self::assertSame(self::RESOURCE, $authorization->getResource());
    }
  }

  public function testTheStateIsOptional(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient();
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $query = self::query($this->consent(self::authorizeParameters($clientId, $challenge, ['state' => null])));

    self::assertSame(['code', 'iss'], array_keys($query));
  }

  public function testTheRedirectUriKeepsItsQuery(): void
  {
    [, $challenge] = self::pkce();
    $clientId = $this->newClient(['https://chatgpt.com/connector/oauth?id=abc']);
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $location = $this->consent(self::authorizeParameters($clientId, $challenge, ['redirect_uri' => 'https://chatgpt.com/connector/oauth?id=abc']));

    self::assertStringStartsWith('https://chatgpt.com/connector/oauth?id=abc&code=', $location);
  }
}
