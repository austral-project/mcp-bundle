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
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Token Revoke Command: austral:mcp:token:revoke.
 *
 * Revokes a personal access token to the MCP server, by its id (austral:mcp:token:list): the token is refused
 * from now on, it stays in the list as revoked.
 *
 *   php bin/console austral:mcp:token:revoke 0193a5c2-...
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TokenRevokeCommand extends Command
{
  /**
   * TokenRevokeCommand constructor
   *
   * @param McpAccessTokenEntityManager $tokens
   * @param ClockInterface|null         $clock
   */
  public function __construct(
    private readonly McpAccessTokenEntityManager $tokens,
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
      ->setDescription('Revokes a personal access token to the MCP server')
      ->addArgument('id', InputArgument::REQUIRED, 'Id of the token (austral:mcp:token:list)');
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);

    $id = $input->getArgument('id');
    $token = \is_string($id) && '' !== $id ? $this->tokens->retrieveById($id) : null;
    if (!$token instanceof McpAccessTokenInterface)
    {
      $io->error(\sprintf('No access token "%s".', \is_string($id) ? $id : ''));

      return Command::FAILURE;
    }
    if (null !== $token->getRevokedAt())
    {
      $io->note(\sprintf('The token "%s" was already revoked on %s.', $token->getName(), $token->getRevokedAt()->format('Y-m-d H:i')));

      return Command::SUCCESS;
    }
    $token->setRevokedAt($this->clock?->now() ?? new \DateTimeImmutable());
    $this->tokens->update($token);
    $io->success(\sprintf('Token "%s" of %s revoked.', $token->getName(), $token->getUser()->getUserIdentifier()));

    return Command::SUCCESS;
  }
}
