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
use Austral\McpBundle\Bridge\Admin\AccessTokenAdmin;
use Austral\McpBundle\Tests\Fixtures\McpTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Austral Access Token Module Test.
 *
 * The module mcp/tokens: the tokens of every user, read only (no route but its list), for root only by default (an
 * administrator without its role is refused), never a token nor its hash.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class AccessTokenModuleTest extends McpTestCase
{
  private const string LIST = '/austral-admin/mcp/tokens';

  public function testRootListsEveryToken(): void
  {
    [$editorToken, $editorEntity] = $this->accessToken('editor', name: 'Claude of the editor');
    [$revokedToken, $revoked] = $this->accessToken('visitor', revokedAt: '-1 day', name: 'Mistral of the visitor');
    [$expiredToken, $expired] = $this->accessToken('root', expiresAt: '-1 day', name: 'ChatGPT of root');
    $this->client->loginUser($this->findUser('root'), 'austral_admin');

    $crawler = $this->client->request('GET', self::LIST);

    self::assertResponseIsSuccessful();
    $html = (string) $this->client->getResponse()->getContent();
    foreach (['Claude of the editor', 'Mistral of the visitor', 'ChatGPT of root', 'editor@austral.dev', 'visitor@austral.dev', 'Active', 'Revoked', 'Expired', $editorEntity->getTokenPrefix().'…'] as $text)
    {
      self::assertStringContainsString($text, $html);
    }
    // Never a token nor its hash
    foreach ([$editorToken, $revokedToken, $expiredToken, $editorEntity->getTokenHash(), $revoked->getTokenHash(), $expired->getTokenHash()] as $secret)
    {
      self::assertStringNotContainsString($secret, $html);
    }
    // Read only: no POST form to the module (the form of the filters is a GET), no link to a change of a token
    self::assertCount(0, $crawler->filterXPath("//form[@method='post'][contains(@action, '/mcp/tokens')]"));
    self::assertCount(0, $crawler->filterXPath("//*[contains(@data-confirm-url, '/mcp/tokens') or contains(@data-url, '/mcp/tokens')]"));
    self::assertCount(0, $crawler->filterXPath("//a[contains(@href, '/mcp/tokens/')]"));
  }

  public function testAnAdministratorWithoutTheRoleIsRefused(): void
  {
    $this->accessToken('editor');
    foreach (['visitor', 'editor'] as $username)
    {
      $this->client->loginUser($this->findUser($username), 'austral_admin');

      $this->client->request('GET', self::LIST);

      self::assertResponseStatusCodeSame(403, "{$username} reads the tokens.");
    }
  }

  public function testTheRoleIsOnlyGivenByDefaultToRoot(): void
  {
    $registry = $this->service(ModuleRegistry::class);
    $definition = $registry->get('mcp/tokens');

    self::assertSame('ROLE_MCP_TOKENS', ModuleRoles::role($definition, ModuleAction::LIST));
    // Only its list: no role of a change to give
    self::assertSame(['ROLE_MCP_TOKENS' => ModuleAction::LIST], ModuleRoles::roles($definition));
    self::assertSame(AccessTokenAdmin::class, $definition->getAdminId());
  }

  public function testTheModuleHasNoRouteOfChange(): void
  {
    $router = $this->service(RouterInterface::class);
    $actions = [];
    foreach ($router->getRouteCollection() as $route)
    {
      if ('mcp/tokens' === $route->getDefault(AdminRouteLoader::ATTRIBUTE_MODULE))
      {
        $actions[] = $route->getDefault(AdminRouteLoader::ATTRIBUTE_ACTION);
        self::assertSame(['GET'], $route->getMethods());
      }
    }

    self::assertSame([ModuleAction::LIST], $actions);
  }

  public function testTheActionsOfChangeDoNotExist(): void
  {
    [, $token] = $this->accessToken('editor');
    $this->client->loginUser($this->findUser('root'), 'austral_admin');
    $id = $token->getId();

    foreach ([['GET', self::LIST.'/new'], ['GET', self::LIST."/{$id}/edit"], ['POST', self::LIST."/{$id}/delete"], ['POST', self::LIST."/{$id}/duplicate"], ['POST', self::LIST.'/delete-all']] as [$method, $url])
    {
      $this->client->request($method, $url);
      self::assertContains($this->client->getResponse()->getStatusCode(), [404, 405], "{$method} {$url} exists.");
    }
    self::assertNull($this->doctrine()->find($token::class, $id)?->getRevokedAt());
  }
}
