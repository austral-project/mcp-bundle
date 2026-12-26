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

namespace Austral\McpBundle\Tests\Command;

use Austral\McpBundle\Command\TokenCreateCommand;
use Austral\McpBundle\Command\TokenListCommand;
use Austral\McpBundle\Command\TokenRevokeCommand;
use Austral\McpBundle\EntityManager\McpAccessTokenEntityManager;
use Austral\McpBundle\Security\AccessTokenGenerator;
use Austral\McpBundle\Security\AccessTokenIssuer;
use Austral\McpBundle\Tests\Fixtures\Entity\McpAccessToken;
use Austral\McpBundle\Tests\Fixtures\FrozenClock;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Austral Token Commands Test.
 *
 * austral:mcp:token:create shows the token once and stores only its hash; austral:mcp:token:list shows the tokens
 * and their status, never the tokens; austral:mcp:token:revoke refuses a token from now on.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TokenCommandsTest extends McpTestCase
{
  public function testATokenIsCreatedAndShownOnce(): void
  {
    $tester = new CommandTester($this->createCommand());

    self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'editor@austral.dev', '--name' => 'Claude', '--days' => '30']));
    $display = $tester->getDisplay(true);
    self::assertSame(1, preg_match('/austral_mcp_[0-9a-f]{64}/', $display, $match));
    self::assertStringContainsString('Token "Claude" of editor@austral.dev created, it expires on 2027-01-08 10:00.', (string) preg_replace('/\s+/', ' ', $display), 'The message is cut at the width of the terminal.');

    $tokens = $this->tokens();
    self::assertCount(1, $tokens);
    $token = $tokens[0];
    self::assertSame('Claude', $token->getName());
    self::assertSame('editor', $token->getUser()->getUsername());
    self::assertSame(hash('sha256', $match[0]), $token->getTokenHash());
    self::assertSame(substr($match[0], 0, AccessTokenGenerator::DISPLAY_LENGTH), $token->getTokenPrefix());
    self::assertEquals(new \DateTimeImmutable('2027-01-08 10:00:00'), $token->getExpiresAt());
    // The date of creation is the date of the clock of the application, not of the construction of the entity
    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:00:00'), $token->getCreatedAt());
    self::assertNull($token->getLastUsedAt());
    self::assertNull($token->getRevokedAt());
    // The token itself is not stored
    self::assertStringNotContainsString($match[0], (string) json_encode($token->arrayObject()));
  }

  public function testTheDefaultsOfATokenAndTheUserById(): void
  {
    $tester = new CommandTester($this->createCommand());

    self::assertSame(Command::SUCCESS, $tester->execute(['user' => (string) $this->findUser('root')->getId()]));
    $token = $this->tokens()[0];
    self::assertSame('MCP', $token->getName());
    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:00:00')->modify('+'.TokenCreateCommand::DEFAULT_DAYS.' days'), $token->getExpiresAt());
  }

  public function testAnUnknownUser(): void
  {
    $tester = new CommandTester($this->createCommand());

    self::assertSame(Command::FAILURE, $tester->execute(['user' => 'nobody']));
    self::assertStringContainsString('No user "nobody".', $tester->getDisplay(true));
    self::assertSame([], $this->tokens());
  }

  /**
   * invalidOptions
   *
   * @return iterable<string, array{array<string, string>, string}>
   */
  public static function invalidOptions(): iterable
  {
    yield 'no day' => [['--days' => '0'], '--days must be a number of days, from 1 to 365.'];
    yield 'too many days' => [['--days' => '366'], '--days must be a number of days, from 1 to 365.'];
    yield 'not a number' => [['--days' => '1d'], '--days must be a number of days, from 1 to 365.'];
    yield 'empty name' => [['--name' => '  '], '--name must contain from 1 to 100 characters.'];
    yield 'name too long' => [['--name' => str_repeat('a', 101)], '--name must contain from 1 to 100 characters.'];
  }

  /**
   * @param array<string, string> $options
   */
  #[DataProvider('invalidOptions')]
  public function testTheOptionsAreChecked(array $options, string $message): void
  {
    $tester = new CommandTester($this->createCommand());

    self::assertSame(Command::INVALID, $tester->execute(['user' => 'editor'] + $options));
    self::assertStringContainsString($message, preg_replace('/\s+/', ' ', $tester->getDisplay(true)) ?? '');
    self::assertSame([], $this->tokens());
  }

  public function testTheTokensAreListedWithTheirStatus(): void
  {
    [$valid] = $this->accessToken('editor', '2027-01-01 00:00:00', null, 'Claude');
    $this->accessToken('editor', '2026-12-01 00:00:00', null, 'Mistral');
    [, $revoked] = $this->accessToken('root', '2027-01-01 00:00:00', '2026-12-08 00:00:00', 'ChatGPT');
    $tester = new CommandTester($this->listCommand());

    self::assertSame(Command::SUCCESS, $tester->execute([]));
    $lines = $this->lines($tester->getDisplay(true));
    self::assertMatchesRegularExpression('/Claude\s+austral_mcp_\w{4}….*\s+valid$/u', $lines['Claude']);
    self::assertMatchesRegularExpression('/Mistral.*\s+expired$/u', $lines['Mistral']);
    self::assertMatchesRegularExpression('/ChatGPT.*\s+revoked$/u', $lines['ChatGPT']);
    self::assertStringContainsString($revoked->getId(), $lines['ChatGPT']);
    // The user is shown by his email, never by his identifier (his id)
    self::assertStringContainsString('editor@austral.dev', $lines['Claude']);
    self::assertStringNotContainsString((string) $this->findUser('editor')->getId(), $tester->getDisplay(true));
    self::assertStringNotContainsString($valid, $tester->getDisplay(true));
    self::assertStringNotContainsString($revoked->getTokenHash(), $tester->getDisplay(true));
  }

  public function testTheTokensOfAUser(): void
  {
    $this->accessToken('editor', name: 'Claude');
    $this->accessToken('root', name: 'ChatGPT');
    $tester = new CommandTester($this->listCommand());

    self::assertSame(Command::SUCCESS, $tester->execute(['user' => 'root']));
    self::assertSame(['ChatGPT'], array_keys($this->lines($tester->getDisplay(true))));
  }

  public function testNoToken(): void
  {
    $tester = new CommandTester($this->listCommand());

    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('No access token.', $tester->getDisplay(true));
  }

  public function testTheTokensOfAnUnknownUser(): void
  {
    $tester = new CommandTester($this->listCommand());

    self::assertSame(Command::FAILURE, $tester->execute(['user' => 'nobody']));
    self::assertStringContainsString('No user "nobody".', $tester->getDisplay(true));
  }

  public function testATokenIsRevoked(): void
  {
    [, $token] = $this->accessToken('editor', '2027-01-01 00:00:00');
    $tester = new CommandTester($this->revokeCommand());

    self::assertSame(Command::SUCCESS, $tester->execute(['id' => $token->getId()]));
    self::assertStringContainsString('Token "Claude" of editor@austral.dev revoked.', $tester->getDisplay(true));
    $saved = $this->tokens()[0];
    self::assertEquals(new \DateTimeImmutable('2026-12-09 10:00:00'), $saved->getRevokedAt());
    self::assertFalse($saved->isValid(new \DateTimeImmutable('2026-12-09 10:00:00')));
  }

  public function testATokenIsRevokedOnce(): void
  {
    [, $token] = $this->accessToken('editor', '2027-01-01 00:00:00', '2026-12-01 08:00:00');
    $tester = new CommandTester($this->revokeCommand());

    self::assertSame(Command::SUCCESS, $tester->execute(['id' => $token->getId()]));
    self::assertStringContainsString('The token "Claude" was already revoked on 2026-12-01 08:00.', $tester->getDisplay(true));
    self::assertEquals(new \DateTimeImmutable('2026-12-01 08:00:00'), $this->tokens()[0]->getRevokedAt());
  }

  public function testAnUnknownTokenCannotBeRevoked(): void
  {
    $tester = new CommandTester($this->revokeCommand());

    self::assertSame(Command::FAILURE, $tester->execute(['id' => 'unknown']));
    self::assertStringContainsString('No access token "unknown".', $tester->getDisplay(true));
  }

  /**
   * createCommand
   *
   * @return TokenCreateCommand
   */
  private function createCommand(): TokenCreateCommand
  {
    return new TokenCreateCommand($this->service(UserEntityManagerInterface::class), new AccessTokenIssuer($this->service(McpAccessTokenEntityManager::class), new AccessTokenGenerator(), self::clock()));
  }

  /**
   * listCommand
   *
   * @return TokenListCommand
   */
  private function listCommand(): TokenListCommand
  {
    return new TokenListCommand($this->service(McpAccessTokenEntityManager::class), $this->service(UserEntityManagerInterface::class), self::clock());
  }

  /**
   * revokeCommand
   *
   * @return TokenRevokeCommand
   */
  private function revokeCommand(): TokenRevokeCommand
  {
    return new TokenRevokeCommand($this->service(McpAccessTokenEntityManager::class), self::clock());
  }

  /**
   * clock
   *
   * @return FrozenClock
   */
  private static function clock(): FrozenClock
  {
    return new FrozenClock('2026-12-09 10:00:00');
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

  /**
   * lines
   * Lines of the table of the tokens, by name of token.
   *
   * @param string $display
   *
   * @return array<string, string>
   */
  private function lines(string $display): array
  {
    $lines = [];
    foreach (explode("\n", $display) as $line)
    {
      if (1 === preg_match('/^\s*[0-9a-f-]{36}\s+\S+\s+(\S+)/', $line, $match))
      {
        $lines[$match[1]] = rtrim($line);
      }
    }

    return $lines;
  }
}
