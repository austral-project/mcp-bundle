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

use Austral\McpBundle\OAuth\OAuthPurger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral OAuth Purge Command: austral:mcp:oauth:purge.
 *
 * Deletes the codes and tokens expired, the authorizations revoked or no longer connected and the clients unused
 * (OAuthPurger). To run regularly, once a day for instance (cron, scheduler).
 *
 *   php bin/console austral:mcp:oauth:purge
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class OAuthPurgeCommand extends Command
{
  /**
   * OAuthPurgeCommand constructor
   *
   * @param OAuthPurger $purger
   */
  public function __construct(
    private readonly OAuthPurger $purger,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  protected function configure(): void
  {
    $this->setDescription('Deletes the OAuth codes and tokens expired, the authorizations revoked and the clients unused of the MCP server');
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $result = $this->purger->purge();
    new SymfonyStyle($input, $output)->success(\sprintf(
      'Deleted: %d codes, %d tokens, %d authorizations, %d clients.',
      $result['codes'],
      $result['tokens'],
      $result['authorizations'],
      $result['clients'],
    ));

    return Command::SUCCESS;
  }
}
