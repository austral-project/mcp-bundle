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

use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Routing\AdminRouteLoader;
use Austral\AdminBundle\Security\ModuleRoles;
use Austral\McpBundle\Bridge\Admin\OAuthAuthorizationAdmin;
use Austral\McpBundle\Tests\Fixtures\OAuthTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Austral Application Module Test.
 *
 * The module mcp/applications: the OAuth authorizations of every user, read only (no route but its list), with the
 * role ROLE_MCP_APPLICATIONS (root only by default, as ROLE_MCP_TOKENS), never a code nor a token.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ApplicationModuleTest extends OAuthTestCase
{
  private const string LIST = '/austral-admin/mcp/applications';

  public function testRootListsEveryApplication(): void
  {
    $editor = $this->tokens($this->newClient(name: 'Claude of the editor'), 'editor', false);
    $root = $this->tokens($this->newClient(name: 'ChatGPT of root'), 'root');
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $crawler = $this->client->request('GET', self::LIST);

    self::assertResponseIsSuccessful();
    $html = (string) $this->client->getResponse()->getContent();
    foreach (['Claude of the editor', 'ChatGPT of root', 'editor@austral.dev', 'claude.ai', 'Read and write', 'Active'] as $text)
    {
      self::assertStringContainsString($text, $html);
    }
    self::assertStringNotContainsString('mcp:', $html, 'The rights are translated.');
    foreach ([$editor, $root] as $tokens)
    {
      self::assertIsString($tokens['access_token']);
      self::assertIsString($tokens['refresh_token']);
      self::assertStringNotContainsString($tokens['access_token'], $html);
      self::assertStringNotContainsString($tokens['refresh_token'], $html);
    }
    // Read only
    self::assertCount(0, $crawler->filterXPath("//form[@method='post'][contains(@action, '/mcp/applications')]"));
    self::assertCount(0, $crawler->filterXPath("//a[contains(@href, '/mcp/applications/')]"));
  }

  public function testAnAdministratorWithoutTheRoleIsRefused(): void
  {
    foreach (['visitor', 'editor'] as $username)
    {
      $this->client->loginUser($this->findUser($username), 'austral_admin');

      $this->client->request('GET', self::LIST);

      self::assertResponseStatusCodeSame(403, "{$username} reads the applications.");
    }
  }

  public function testTheRoleOfTheModule(): void
  {
    $definition = $this->service(ModuleRegistry::class)->get('mcp/applications');

    self::assertSame(['ROLE_MCP_APPLICATIONS' => ModuleAction::LIST], ModuleRoles::roles($definition));
    self::assertSame(OAuthAuthorizationAdmin::class, $definition->getAdminId());
  }

  public function testTheModuleHasNoRouteOfChange(): void
  {
    $actions = [];
    foreach ($this->service(RouterInterface::class)->getRouteCollection() as $route)
    {
      if ('mcp/applications' === $route->getDefault(AdminRouteLoader::ATTRIBUTE_MODULE))
      {
        $actions[] = $route->getDefault(AdminRouteLoader::ATTRIBUTE_ACTION);
        self::assertSame(['GET'], $route->getMethods());
      }
    }

    self::assertSame([ModuleAction::LIST], $actions);
  }
}
