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

namespace Austral\McpBundle\Command;

use Austral\McpBundle\Entity\Interfaces\McpAccessTokenInterface;
use Austral\McpBundle\EntityManager\McpAccessTokenEntityManager;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Token List Command: austral:mcp:token:list.
 *
 * Lists the personal access tokens to the MCP server, of every user or of one: their id (to revoke them), name,
 * prefix, dates and status. Never the tokens themselves, which are not stored.
 *
 *   php bin/console austral:mcp:token:list
 *   php bin/console austral:mcp:token:list you@example.com
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TokenListCommand extends Command
{
  /**
   * TokenListCommand constructor
   *
   * @param McpAccessTokenEntityManager $tokens
   * @param UserEntityManagerInterface  $users
   * @param ClockInterface|null         $clock
   */
  public function __construct(
    private readonly McpAccessTokenEntityManager $tokens,
    private readonly UserEntityManagerInterface $users,
    private readonly ?ClockInterface $clock = null,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  protected function configure(): void
  {
    $this
      ->setDescription('Lists the personal access tokens to the MCP server')
      ->addArgument('user', InputArgument::OPTIONAL, 'Username, email or id of the user (every user by default)');
  }

  /**
   * {@inheritDoc}
   *
   * @throws \LogicException when the entity manager has no repository of tokens
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);

    $login = $input->getArgument('user');
    $user = null;
    if (\is_string($login) && '' !== $login)
    {
      $user = $this->users->retrieveByLogin($login) ?? $this->users->retrieveUserById($login);
      if (null === $user)
      {
        $io->error(\sprintf('No user "%s".', $login));

        return Command::FAILURE;
      }
    }
    $repository = $this->tokens->getRepository() ?? throw new \LogicException('The entity manager of the access tokens has no repository.');
    $now = $this->clock?->now() ?? new \DateTimeImmutable();
    $rows = array_map(static fn (McpAccessTokenInterface $token): array => [
      $token->getId(),
      $token->getUser()->getUserIdentifier(),
      $token->getName(),
      $token->getTokenPrefix().'…',
      $token->getCreatedAt()->format('Y-m-d H:i'),
      $token->getExpiresAt()->format('Y-m-d H:i'),
      $token->getLastUsedAt()?->format('Y-m-d H:i') ?? '-',
      match (true)
      {
        null !== $token->getRevokedAt() => 'revoked',
        !$token->isValid($now) => 'expired',
        default => 'valid',
      },
    ], $repository->selectByUser($user));
    if ([] === $rows)
    {
      $io->note('No access token.');

      return Command::SUCCESS;
    }
    $io->table(['Id', 'User', 'Name', 'Token', 'Created', 'Expires', 'Last used', 'Status'], $rows);

    return Command::SUCCESS;
  }
}
