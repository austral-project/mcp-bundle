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

use Austral\McpBundle\Security\AccessTokenIssuer;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Token Create Command: austral:mcp:token:create.
 *
 * Creates a personal access token of a user to the MCP server, with the AccessTokenIssuer (the same rules as
 * "my account" in the admin). The token is shown once: only its SHA-256 is stored. The AI sends it in the header
 * "Authorization: Bearer <token>".
 *
 *   php bin/console austral:mcp:token:create you@example.com --name="Claude" --days=30
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TokenCreateCommand extends Command
{
  /**
   * Days before a token expires, without --days.
   */
  public const int DEFAULT_DAYS = AccessTokenIssuer::DEFAULT_DAYS;

  /**
   * Days before a token expires, at most.
   */
  public const int MAX_DAYS = AccessTokenIssuer::MAX_DAYS;

  /**
   * TokenCreateCommand constructor
   *
   * @param UserEntityManagerInterface $users
   * @param AccessTokenIssuer          $issuer
   */
  public function __construct(
    private readonly UserEntityManagerInterface $users,
    private readonly AccessTokenIssuer $issuer,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  protected function configure(): void
  {
    $this
      ->setDescription('Creates a personal access token of a user to the MCP server, shown once')
      ->addArgument('user', InputArgument::REQUIRED, 'Username, email or id of the user')
      ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Name of the token (the AI or the device that uses it)', 'MCP')
      ->addOption('days', null, InputOption::VALUE_REQUIRED, \sprintf('Days before the token expires, %d at most', self::MAX_DAYS), (string) self::DEFAULT_DAYS);
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);

    $login = $input->getArgument('user');
    $user = \is_string($login) && '' !== $login ? $this->users->retrieveByLogin($login) ?? $this->users->retrieveUserById($login) : null;
    if (null === $user)
    {
      $io->error(\sprintf('No user "%s".', \is_string($login) ? $login : ''));

      return Command::FAILURE;
    }
    $days = $input->getOption('days');
    if (!\is_string($days) || 1 !== preg_match('/^[1-9]\d*$/D', $days) || (int) $days > self::MAX_DAYS)
    {
      $io->error(\sprintf('--days must be a number of days, from 1 to %d.', self::MAX_DAYS));

      return Command::INVALID;
    }
    $name = $input->getOption('name');
    $name = \is_string($name) ? trim($name) : '';
    if (!AccessTokenIssuer::isValidName($name))
    {
      $io->error(\sprintf('--name must contain from 1 to %d characters.', AccessTokenIssuer::NAME_MAX_LENGTH));

      return Command::INVALID;
    }

    $issued = $this->issuer->issue($user, $name, (int) $days);

    $io->success(\sprintf('Token "%s" of %s created, it expires on %s.', $issued->entity->getName(), $user->getUserIdentifier(), $issued->entity->getExpiresAt()->format('Y-m-d H:i')));
    $io->writeln('Copy it now, it will not be shown again:');
    $io->newLine();
    $io->writeln($issued->token);
    $io->newLine();

    return Command::SUCCESS;
  }
}
