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

namespace Austral\McpBundle\Tests\Security;

use Austral\McpBundle\Listener\PasswordResetListener;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use Austral\SecurityBundle\Event\PasswordResetEvent;
use Austral\SecurityBundle\Event\SecurityEvents;
use Austral\SecurityBundle\Password\PasswordResetManager;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Password Reset Test.
 *
 * A forgotten password reset, in the admin and by the code of the application (PasswordResetManager), revokes the personal
 * tokens and the OAuth authorizations of the user, not those of the others; a password changed in "my account" does not.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PasswordResetTest extends OAuthTestCase
{
  private const string PASSWORD = 'Abcdefg1';

  /**
   * {@inheritDoc}
   */
  protected static function adminConfig(): array
  {
    return ['security' => ['password_reset' => true]];
  }

  /**
   * testAResetInTheAdminRevokesEveryAccess
   *
   * @return void
   */
  public function testAResetInTheAdminRevokesEveryAccess(): void
  {
    $this->assertEveryAccessIsRevoked(function (string $token): void {
      $this->client->getCookieJar()->clear();
      $crawler = $this->client->request('GET', "/austral-admin/password/reset/{$token}");
      self::assertResponseIsSuccessful();
      $form = $crawler->filterXPath("//form[descendant::input[@type='password']]")->form();
      foreach ($form->all() as $field)
      {
        if (str_contains(strtolower($field->getName()), 'password'))
        {
          $field->setValue(self::PASSWORD);
        }
      }
      $this->client->submit($form);
      self::assertResponseRedirects();
    });
  }

  /**
   * testAResetInTheApplicationRevokesEveryAccess
   * The pages of the members call PasswordResetManager::reset() themselves.
   *
   * @return void
   */
  public function testAResetInTheApplicationRevokesEveryAccess(): void
  {
    $this->assertEveryAccessIsRevoked(function (string $token): void {
      $this->passwordReset()->reset($token, self::PASSWORD);
    });
  }

  /**
   * testAnEmailThatFailsDoesNotKeepTheAccesses
   * The listener of the bundle is called before those of the application.
   *
   * @return void
   */
  public function testAnEmailThatFailsDoesNotKeepTheAccesses(): void
  {
    [$token] = $this->accessToken('root');
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->addListener(SecurityEvents::PASSWORD_RESET, static function (PasswordResetEvent $event): void {
      throw new \RuntimeException('No mail server.');
    });
    try
    {
      $this->passwordReset()->reset($this->resetToken('root'), self::PASSWORD);
      self::fail('The error of the application is not hidden.');
    }
    catch (\RuntimeException)
    {
      $this->doctrine()->clear();
      self::assertSame(401, $this->mcp($token, 'tools/list')[0]);
    }
  }

  /**
   * testAnInvalidLinkRevokesNothing
   *
   * @return void
   */
  public function testAnInvalidLinkRevokesNothing(): void
  {
    [$token] = $this->accessToken('root');
    $this->resetToken('root');
    $this->client->request('GET', '/austral-admin/password/reset/'.str_repeat('0', 72));

    self::assertSame(200, $this->mcp($token, 'tools/list')[0], 'Asking for a link is not enough either.');
  }

  /**
   * testTheEntitiesTheApplicationDoesNotHaveAreLeftOut
   * Without OAuth, then without any entity of the bundle: a class that does not exist or is not an entity.
   *
   * @return void
   */
  public function testTheEntitiesTheApplicationDoesNotHaveAreLeftOut(): void
  {
    [$token] = $this->accessToken('root');
    $oauth = $this->tokens($this->newClient());
    self::assertIsString($oauth['access_token']);
    $event = new PasswordResetEvent($this->findUser('root'));
    $missing = 'App\Entity\Missing\McpOAuthToken';

    new PasswordResetListener($this->doctrine(), $missing, \stdClass::class, $missing)->onPasswordReset($event);
    $this->doctrine()->clear();
    self::assertSame(200, $this->mcp($token, 'tools/list')[0]);

    new PasswordResetListener($this->doctrine(), McpAccessToken::class, $missing, $missing)->onPasswordReset($event);
    $this->doctrine()->clear();
    self::assertSame(401, $this->mcp($token, 'tools/list')[0]);
    self::assertSame(200, $this->mcp($oauth['access_token'], 'tools/list')[0]);
  }

  /**
   * testAPasswordChangedInMyAccountRevokesNothing
   *
   * @return void
   */
  public function testAPasswordChangedInMyAccountRevokesNothing(): void
  {
    [$token] = $this->accessToken('root');
    $oauth = $this->tokens($this->newClient());
    $this->client->loginUser($this->findUser('root'), 'austral_admin');
    $form = $this->client->request('GET', '/austral-admin/me')->filterXPath("//form[@name='form']")->form([
      'form[plainPassword][first]' => self::PASSWORD,
      'form[plainPassword][second]' => self::PASSWORD,
      'form[currentPassword]' => 'secret',
    ]);
    $this->client->submit($form);
    self::assertResponseRedirects();
    $this->doctrine()->clear();
    self::assertSame(self::PASSWORD, $this->findUser('root')->getPassword());

    foreach ([$token, $oauth['access_token']] as $access)
    {
      self::assertIsString($access);
      self::assertSame(200, $this->mcp($access, 'tools/list')[0]);
    }
  }

  /**
   * assertEveryAccessIsRevoked
   *
   * @param \Closure(string): void $reset Resets the password of "root" with the token of a link
   *
   * @return void
   */
  private function assertEveryAccessIsRevoked(\Closure $reset): void
  {
    $clientId = $this->newClient();
    [$personal] = $this->accessToken('root');
    [, $old] = $this->accessToken('root', revokedAt: '2026-01-01 10:00:00');
    [$otherPersonal] = $this->accessToken('visitor');
    $oauth = $this->tokens($clientId);
    $otherOauth = $this->tokens($clientId, 'visitor');
    [$code, $verifier] = $this->authorizationCode($clientId);
    [$otherCode, $otherVerifier] = $this->authorizationCode($clientId, 'visitor');
    self::assertIsString($oauth['access_token']);
    self::assertIsString($oauth['refresh_token']);
    self::assertIsString($otherOauth['access_token']);
    self::assertIsString($otherOauth['refresh_token']);
    self::assertSame(200, $this->mcp($personal, 'tools/list')[0]);
    self::assertSame(200, $this->mcp($oauth['access_token'], 'tools/list')[0]);

    $reset($this->resetToken('root'));
    $this->doctrine()->clear();
    self::assertSame(self::PASSWORD, $this->findUser('root')->getPassword());

    self::assertSame(401, $this->mcp($personal, 'tools/list')[0]);
    self::assertSame(401, $this->mcp($oauth['access_token'], 'tools/list')[0]);
    self::assertSame([400, 'invalid_grant'], $this->refresh($clientId, $oauth['refresh_token']));
    self::assertSame([400, 'invalid_grant'], $this->exchange($clientId, $code, $verifier));
    foreach ($this->oauthTokens() as $token)
    {
      self::assertSame('root' === $token->getAuthorization()->getUser()->getUserIdentifier(), null !== $token->getRevokedAt());
    }
    self::assertSame('2026-01-01', $this->doctrine()->getRepository(McpAccessToken::class)->find($old->getId())?->getRevokedAt()?->format('Y-m-d'), 'The date of a token already revoked is kept.');

    // The other user keeps everything
    self::assertSame(200, $this->mcp($otherPersonal, 'tools/list')[0]);
    self::assertSame(200, $this->mcp($otherOauth['access_token'], 'tools/list')[0]);
    self::assertSame([200, null], $this->refresh($clientId, $otherOauth['refresh_token']));
    self::assertSame([200, null], $this->exchange($clientId, $otherCode, $otherVerifier));
  }

  /**
   * resetToken
   *
   * @param string $username
   *
   * @return string Token of the link sent to the user
   */
  private function resetToken(string $username): string
  {
    $link = '';
    $this->passwordReset()->request($username, static function (string $token) use (&$link): string {
      return $link = $token;
    });

    return $link;
  }

  /**
   * passwordReset
   *
   * @return PasswordResetManager
   */
  private function passwordReset(): PasswordResetManager
  {
    return $this->service(PasswordResetManager::class);
  }

  /**
   * refresh
   *
   * @param string $clientId
   * @param string $refreshToken
   *
   * @return array{int, mixed} Status and error
   */
  private function refresh(string $clientId, string $refreshToken): array
  {
    [$status, $body] = $this->tokenRequest(['grant_type' => 'refresh_token', 'client_id' => $clientId, 'refresh_token' => $refreshToken]);

    return [$status, $body['error'] ?? null];
  }

  /**
   * exchange
   *
   * @param string $clientId
   * @param string $code
   * @param string $verifier
   *
   * @return array{int, mixed} Status and error
   */
  private function exchange(string $clientId, string $code, string $verifier): array
  {
    [$status, $body] = $this->tokenRequest([
      'grant_type' => 'authorization_code',
      'client_id' => $clientId,
      'code' => $code,
      'redirect_uri' => self::REDIRECT_URI,
      'code_verifier' => $verifier,
    ]);

    return [$status, $body['error'] ?? null];
  }
}
