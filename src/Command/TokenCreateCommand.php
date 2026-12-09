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
use Austral\McpBundle\Security\AccessTokenGenerator;
use Austral\SecurityBundle\EntityManager\Interfaces\UserEntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Token Create Command: austral:mcp:token:create.
 *
 * Creates a personal access token of a user to the MCP server. The token is shown once: only its SHA-256 is
 * stored. The AI sends it in the header "Authorization: Bearer <token>".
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
  public const int DEFAULT_DAYS = 90;

  /**
   * Days before a token expires, at most.
   */
  public const int MAX_DAYS = 365;

  /**
   * TokenCreateCommand constructor
   *
   * @param McpAccessTokenEntityManager $tokens
   * @param UserEntityManagerInterface  $users
   * @param AccessTokenGenerator        $generator
   * @param ClockInterface|null         $clock
   */
  public function __construct(
    private readonly McpAccessTokenEntityManager $tokens,
    private readonly UserEntityManagerInterface $users,
    private readonly AccessTokenGenerator $generator,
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
      ->setDescription('Creates a personal access token of a user to the MCP server, shown once')
      ->addArgument('user', InputArgument::REQUIRED, 'Username, email or id of the user')
      ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Name of the token (the AI or the device that uses it)', 'MCP')
      ->addOption('days', null, InputOption::VALUE_REQUIRED, \sprintf('Days before the token expires, %d at most', self::MAX_DAYS), (string) self::DEFAULT_DAYS);
  }

  /**
   * {@inheritDoc}
   *
   * @throws \LogicException when the entity of the access tokens does not implement McpAccessTokenInterface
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
    if ('' === $name || mb_strlen($name) > 100)
    {
      $io->error('--name must contain from 1 to 100 characters.');

      return Command::INVALID;
    }

    $token = $this->generator->generate();
    $now = $this->clock?->now() ?? new \DateTimeImmutable();
    $entity = $this->tokens->create();
    if (!$entity instanceof McpAccessTokenInterface)
    {
      throw new \LogicException(\sprintf('The access token entity must implement %s.', McpAccessTokenInterface::class));
    }
    $entity->setUser($user)
      ->setName($name)
      ->setTokenHash($this->generator->hash($token))
      ->setTokenPrefix($this->generator->displayPrefix($token))
      ->setCreatedAt($now)
      ->setExpiresAt($now->modify(\sprintf('+%d days', (int) $days)));
    $this->tokens->update($entity);

    $io->success(\sprintf('Token "%s" of %s created, it expires on %s.', $name, $user->getUserIdentifier(), $entity->getExpiresAt()->format('Y-m-d H:i')));
    $io->writeln('Copy it now, it will not be shown again:');
    $io->newLine();
    $io->writeln($token);
    $io->newLine();

    return Command::SUCCESS;
  }
}
