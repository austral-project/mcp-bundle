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

use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthAuthorization;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthClient;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthCode;
use Austral\McpBundle\Tests\Fixtures\Entity\McpOAuthToken;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Austral OAuth Purge Test.
 *
 * The command austral:mcp:oauth:purge deletes the codes and tokens expired, the authorizations revoked or without
 * any code nor token left, and the clients without authorization unused for a while; it keeps what is still valid
 * (a rotated refresh token not expired included: its reuse is still detected).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class OAuthPurgeTest extends OAuthTestCase
{
  public function testThePurge(): void
  {
    // A valid connection, rotated once
    $activeClient = $this->newClient(name: 'Active');
    $active = $this->tokens($activeClient);
    self::assertIsString($active['refresh_token']);
    self::assertSame(200, $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $active['refresh_token'], 'client_id' => $activeClient])[0]);
    // A revoked connection
    $revokedClient = $this->newClient(name: 'Revoked');
    $revoked = $this->tokens($revokedClient);
    self::assertIsString($revoked['refresh_token']);
    $this->client->request('POST', '/mcp/oauth/revoke', ['token' => $revoked['refresh_token'], 'client_id' => $revokedClient]);
    // A connection whose tokens expired
    $expiredClient = $this->newClient(name: 'Expired');
    $this->tokens($expiredClient);
    $expiredAuthorization = $this->authorizationOf('Expired');
    $this->doctrine()->createQuery('UPDATE '.McpOAuthToken::class.' token SET token.expiresAt = :past WHERE token.authorization = :authorization')
      ->setParameter('past', new \DateTimeImmutable('-1 day'))
      ->setParameter('authorization', $expiredAuthorization->getId())
      ->execute();
    $this->doctrine()->createQuery('UPDATE '.McpOAuthCode::class.' code SET code.expiresAt = :past WHERE code.authorization = :authorization')
      ->setParameter('past', new \DateTimeImmutable('-1 day'))
      ->setParameter('authorization', $expiredAuthorization->getId())
      ->execute();
    // A client never used for 40 days, and a client registered today
    $this->newClient(name: 'Old');
    $this->doctrine()->createQuery('UPDATE '.McpOAuthClient::class.' client SET client.createdAt = :past WHERE client.clientName = :name')
      ->setParameter('past', new \DateTimeImmutable('-40 days'))
      ->setParameter('name', 'Old')
      ->execute();
    $this->newClient(name: 'New');
    $this->doctrine()->clear();

    $tester = new CommandTester(new Application(self::$kernel ?? throw new \LogicException('No kernel.'))->find('austral:mcp:oauth:purge'));
    $tester->execute([]);

    $tester->assertCommandIsSuccessful();
    self::assertStringContainsString('Deleted: 2 codes, 4 tokens, 2 authorizations, 1 clients.', preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '');
    $this->doctrine()->clear();
    self::assertSame(['Active'], array_map(static fn (McpOAuthAuthorization $authorization): ?string => $authorization->getClient()->getClientName(), $this->doctrine()->getRepository(McpOAuthAuthorization::class)->findAll()));
    // The 4 tokens of the active connection: its 2 access tokens, its rotated refresh token and the new one
    self::assertCount(4, $this->doctrine()->getRepository(McpOAuthToken::class)->findAll());
    self::assertCount(1, $this->doctrine()->getRepository(McpOAuthCode::class)->findAll());
    $names = array_map(static fn (McpOAuthClient $client): ?string => $client->getClientName(), $this->doctrine()->getRepository(McpOAuthClient::class)->findAll());
    sort($names);
    self::assertSame(['Active', 'Expired', 'New', 'Revoked'], $names);
  }

  /**
   * authorizationOf
   *
   * @param string $clientName
   *
   * @return McpOAuthAuthorization
   */
  private function authorizationOf(string $clientName): McpOAuthAuthorization
  {
    foreach ($this->authorizations() as $authorization)
    {
      if ($clientName === $authorization->getClient()->getClientName())
      {
        return $authorization;
      }
    }
    self::fail("No authorization of {$clientName}.");
  }
}
