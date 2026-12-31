# Austral Mcp Bundle

[![Version](https://img.shields.io/packagist/v/austral/mcp-bundle?label=version)](https://packagist.org/packages/austral/mcp-bundle)
[![CI](https://github.com/austral-project/mcp-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/mcp-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/mcp-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/mcp-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/mcp-bundle)](LICENSE)

The MCP (Model Context Protocol) server of the site: the AI of the user (Claude, ChatGPT...) connects to the site and reads or changes the content through the modules of the admin, with the same rights as the user in the admin. The AI stays on the side of the user: no API key in the project.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4, with SecurityBundle and the RateLimiter component (`symfony/rate-limiter`, installed with the bundle)
- Doctrine ORM 3
- `austral/admin-bundle` 4.0 or higher, with the public methods `FormPage::createForm()` and `FormPage::save()`
- `austral/form-bundle` 4.0 or higher, with the field option `mcp_description`
- `austral/security-bundle` and `austral/entity-bundle` 4.0 or higher

The server is built on the official MCP SDK for PHP, [`mcp/sdk`](https://github.com/modelcontextprotocol/php-sdk) (installed with the bundle).

## Installation

```bash
composer require austral/mcp-bundle
```

If Composer asks whether to trust the plugin `php-http/discovery` (a dependency of `mcp/sdk`), it is not needed:

```bash
composer config allow-plugins.php-http/discovery false
```

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\McpBundle\AustralMcpBundle::class => ['all' => true],
];
```

The Flex recipe adds `config/packages/austral_mcp.yaml`, the route `config/routes/austral_mcp.yaml` (endpoint `/mcp` by default, see [Path of the MCP server](#path-of-the-mcp-server), the authorization server of OAuth and the routes of "my account" of the admin) and the entities of `App\Entity\Austral\McpBundle`: `McpAccessToken` (table `austral_mcp_access_token`), `McpOAuthClient`, `McpOAuthAuthorization`, `McpOAuthCode` and `McpOAuthToken` (tables `austral_mcp_oauth_*`). Without Flex, create the entities from the skeletons of `src/Skeleton/Entity/` and import the route:

```yaml
# config/routes/austral_mcp.yaml
austral_mcp:
  resource: '@AustralMcpBundle/config/routes.yaml'
```

Create the tables of the access tokens and of OAuth:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Restrict the hosts of the site and protect the endpoint (see [Firewall](#firewall), required), expose the modules (see [Configuration](#configuration)), then let each user connect his AI with OAuth (see [OAuth](#oauth)), create his tokens in "my account" of the admin (see [Access tokens in the admin](#access-tokens-in-the-admin)), or create a token for a user:

```bash
php bin/console austral:mcp:token:create you@example.com --name="Claude"
```

## Configuration

Nothing is exposed until it is declared. Each MCP module is based on a module of the admin: the AI reads and changes the fields of its form, with the rights of the user in the admin.

```yaml
# config/packages/austral_mcp.yaml
austral_mcp:
  path: /mcp                               # the default: path of the MCP server, also %austral_mcp.path%
  host: ~                                  # the default: every host; mcp.example.com, also %austral_mcp.host% (see MCP on a subdomain)
  modules:
    news:                                  # free name, prefix of the tools: news_list, news_get, news_update
      admin_module: news                   # required: path of the module of the admin (e.g. news or security/users)
      description: "News articles of the website"   # what the module holds, for the AI
      actions:                             # list, get and update are enabled by default
        list: true
        get: true
        update: true
      fields:
        exclude: [ publishedAt ]           # fields of the form that the AI can neither read nor change
        descriptions:                      # field => description for the AI, added to the help of the field
          metaTitle: "SEO title, 60 characters max"
      extra_actions:                       # name => service id or class implementing McpModuleActionInterface
        publish: App\Mcp\News\PublishAction
    news-reader:                           # several MCP modules can be based on the same module of the admin
      admin_module: news
      actions:
        update: false
  oauth:                                   # authorization server for the connectors of the AI (see OAuth)
    enabled: true                          # false by default: the personal access tokens only
    access_token_lifetime: 3600            # seconds (5 minutes to 1 day)
    refresh_token_lifetime: 2592000        # seconds, from the last refresh (1 hour to 90 days)
    code_lifetime: 60                      # seconds (10 to 600)
    allowed_redirect_hosts: [ claude.ai, chatgpt.com, localhost, 127.0.0.1 ]   # the default; your list replaces it
    purge:
      unused_client_days: 30               # clients without authorization deleted by austral:mcp:oauth:purge (1 to 365)
  entities:                                # the defaults
    access_token: App\Entity\Austral\McpBundle\McpAccessToken
    oauth_client: App\Entity\Austral\McpBundle\McpOAuthClient
    oauth_authorization: App\Entity\Austral\McpBundle\McpOAuthAuthorization
    oauth_code: App\Entity\Austral\McpBundle\McpOAuthCode
    oauth_token: App\Entity\Austral\McpBundle\McpOAuthToken
```

- **Name of a module**: letters, digits, `_` and `-`. It is the prefix of its tools (`<module>_<action>`); a tool name is 128 characters at most and two modules cannot give the same tool name.
- **`admin_module`**: the path of the module of the admin, never its keyname. It is checked when the container is compiled: an unknown module fails with `The MCP module "news" references the admin module "...", which does not exist.` The module must be a module of entities (an Admin class and an entity manager); a module with variants is refused.
- **`description`** and **`fields.descriptions`**: given to the AI as they are, or translated when they are translation keys (domain `austral`).
- **`fields.exclude`**: names of the fields of the form of the admin module.

### Path of the MCP server

The MCP server answers on `/mcp` by default. `path` changes it, for every URL of the bundle: the endpoint of the server, the endpoints of OAuth (`<path>/oauth/register`, `<path>/oauth/token`, `<path>/oauth/revoke`), the protected resource metadata (`/.well-known/oauth-protected-resource<path>`), the resource and audience of the OAuth tokens, and the URL and the command shown in "my account". It is also the parameter `%austral_mcp.path%`, used by the routes of the bundle and by the firewalls of `security.yaml` (see [Firewall](#firewall)), as `%austral_admin.path%` for the admin. It is not editable in the admin.

```yaml
austral_mcp:
  path: /ai/mcp                            # https://your-site/ai/mcp
```

- The path starts with `/`, does not end with `/` and contains only letters, digits, `/`, `_` and `-` (no empty segment): `/ai/mcp` is valid, `mcp`, `/mcp/`, `/mcp.json` or `/mcp/{id}` are refused when the container is compiled.
- It stays outside of the admin when both can answer on the same host: a path equal to `austral_admin.path`, starting with it (the firewall of the admin matches every URL starting with its path, e.g. `/austral-admin-mcp`) or a parent of it is refused (`The path of the MCP server "austral_mcp.path" (...) must be outside of the path of the admin "austral_admin.path" (...)`). On two different hosts, the paths are free (see [MCP on a subdomain](#mcp-on-a-subdomain)).
- Changing it changes the URL of the server and the audience of the OAuth tokens: the AI connected with the former URL must be connected again with the new one (its OAuth tokens are refused, a personal access token works on the new URL).

### MCP on a subdomain

The MCP server can have its own host, e.g. `https://mcp.example.com/mcp`, apart from the website and from the admin. Without `host` (the default), nothing changes: the server answers on every host of `framework.trusted_hosts`. With `host`, the endpoint of the server, the endpoints of OAuth (`<path>/oauth/*`) and the documents of discovery (`/.well-known/oauth-protected-resource<path>`, `/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server`) only answer on this host (404 on another one) and their URLs are generated on it. It is also the parameter `%austral_mcp.host%` (`""` without host, which means every host), as `%austral_admin.host%` for the admin.

```yaml
# config/packages/austral_mcp.yaml
austral_mcp:
  host: mcp.example.com                    # https://mcp.example.com/mcp

# config/packages/framework.yaml: every host of the site, the host of the MCP server included
framework:
  trusted_hosts: ['^www\.example\.com$', '^mcp\.example\.com$', '^admin\.example\.com$']
```

Add the host to the two firewalls of the MCP server and to its access rule (see [Firewall](#firewall)):

```yaml
security:
  firewalls:
    austral_mcp_oauth:
      pattern: ^(%austral_mcp.path%/oauth/|/\.well-known/oauth-)
      host: '%austral_mcp.host%'
      security: false
    austral_mcp:
      pattern: ^%austral_mcp.path%$
      host: '%austral_mcp.host%'
      # ... as in Firewall
  access_control:
    - { path: '^%austral_mcp.path%$', host: '%austral_mcp.host%', roles: IS_AUTHENTICATED_FULLY }
```

- **A host name only**: letters, digits and `-` in labels separated by dots, without scheme, port, path, placeholder or final dot (`mcp.example.com`), the same rule as `austral_admin.host`; it is lower-cased, and anything else is refused when the container is compiled (`The host of the MCP server must be a host name without scheme, port, path or placeholder (mcp.example.com), or null`). The routes answer on this exact host; the `host` of a firewall is a regular expression, `framework.trusted_hosts` keeps the other hosts out.
- **The pages of the admin stay in the admin**: the MCP tokens and the connected applications of "my account" and the consent of OAuth (`<admin path>/mcp/authorize`) follow the host of the admin (`austral_admin.host`, route host `%austral_admin.host%`), whatever `austral_mcp.host`.
- **OAuth on two hosts**: the issuer and the resource are on the host of the MCP server (`https://mcp.example.com`, `https://mcp.example.com/mcp`), so are the protected resource metadata, the metadata of the authorization server and the endpoints of registration, token and revocation; the `authorization_endpoint` of the metadata is on the host of the admin when it has one (`https://admin.example.com/mcp/authorize`). The user logs in the admin on its host and comes back to the consent; the redirection to the client carries the issuer of the MCP server (`iss=https://mcp.example.com`, RFC 9207). Both hosts must be in `framework.trusted_hosts` and served over HTTPS.
- **Required with OAuth when the admin has its own host**: with `austral_admin.host` and `austral_mcp.oauth.enabled: true`, `austral_mcp.host` must be defined (the consent is on the host of the admin and must know the host of the MCP server), otherwise the container is not compiled (`The admin has its own host "austral_admin.host" (...) and OAuth is enabled ("austral_mcp.oauth.enabled"): define the host of the MCP server "austral_mcp.host"`). Without OAuth, the admin can have a host and the MCP server none (personal access tokens only).
- **Paths**: on two different hosts, the path of the MCP server is free, even inside the path of the admin. On the same host, or when one of them answers on every host, it stays outside of the admin (see [Path of the MCP server](#path-of-the-mcp-server)); an admin at the root of its host (`austral_admin.path: /`) needs a host for the MCP server (refused otherwise: every path of that host belongs to the admin).
- **"My account"** shows the URL on the host of the MCP server (`https://mcp.example.com/mcp`), in the block **Connected applications** to connect an AI with OAuth and on the page of a created token, and the command of Claude Code names the server after it (`mcp-example-com`).
- **No session to share**: the MCP server is stateless (bearer tokens), it needs neither `framework.session.cookie_domain` nor a shared firewall context.
- Changing the host changes the URL of the server and the audience of the OAuth tokens: the AI connected with the former URL must be connected again (its OAuth tokens are refused, a personal access token works on the new URL).

### Descriptions of the fields

The AI reads the fields of the form of the admin module. The description of each field is built from its label and its help (translated), its option `mcp_description` (form-bundle) and `fields.descriptions` of the MCP module, then its format (required, choices, date format, HTML). Use `mcp_description` in the Admin class when the help of the field is not enough for an AI:

```php
use Austral\FormBundle\Field\TextField;

$formMapper->add(TextField::create('metaTitle', [
  'helper' => 'fields.metaTitle.helper',
  'mcp_description' => 'Title shown in the results of the search engines, 60 characters max.',
]));
```

### Extra actions of a module

An extra action is exposed as the tool `<module>_<name>` (lowercase name, not `list`, `get` or `update`); `false` disables an action of a provider for the module (see [Module action providers](#module-action-providers)). It is a service, or a class without arguments registered by the bundle, implementing `Austral\McpBundle\Module\Action\McpModuleActionInterface`. It is listed and run only when the user is granted the action of the admin module it needs:

```php
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\McpBundle\Module\Action\McpModuleActionInterface;
use Symfony\Component\HttpFoundation\Request;

final class PublishAction implements McpModuleActionInterface
{
  public function getDescription(): string
  {
    return 'Publishes a news article.';
  }

  public function getInputSchema(): array
  {
    return ['type' => 'object', 'properties' => ['id' => ['type' => 'string']], 'required' => ['id']];
  }

  public function getRequiredAction(): string
  {
    return ModuleAction::EDIT;
  }

  public function execute(Module $module, Request $request, array $arguments): array|string
  {
    // Read the entity with the queries of the module (EntityQuery of admin-bundle) to keep its restrictions.
    // With rights by object, also check $module->isGranted(ModuleAction::EDIT, $entity).
    return 'Published.';
  }
}
```

### Module action providers

A bundle (or the application) can give extra actions to the MCP modules without configuration, from the class of their entities: below, `<module>_summary` on every module of news articles, whatever its name. A provider is a service implementing `Austral\McpBundle\Module\Action\McpModuleActionProviderInterface`, tagged `austral.mcp.module_action_provider` (automatic for the services of the application implementing it; in a bundle, add the tag explicitly):

```php
use Austral\McpBundle\Module\Action\McpModuleActionProviderInterface;
use Austral\McpBundle\Module\McpModuleDefinition;

final class NewsActionProvider implements McpModuleActionProviderInterface
{
  public function __construct(private readonly SummaryAction $summary)
  {
  }

  public function getActions(McpModuleDefinition $definition, string $entityClass): array
  {
    return is_a($entityClass, News::class, true) ? ['summary' => $this->summary] : [];
  }
}
```

- `getActions()` is called once per module and per request, when the tools are indexed: before any right is checked and without request. Decide on the definition of the module and the class of its entities only; never read the database there. The names are lowercase words (`[a-z][a-z0-9_-]*`), never `list`, `get` or `update`.
- An action of the configuration (`extra_actions`) has priority: a provider action with the same name is ignored for this module. Two providers that give the same name to a module, an invalid name, or a tool name already used by another module are an error (`\LogicException`).
- `false` disables an action of a provider for one module; the generic actions (`actions`) do not: `actions: { get: false }` removes `<module>_get`, never an action of a provider.

  ```yaml
  austral_mcp:
    modules:
      news:
        admin_module: news
        extra_actions:
          summary: false   # no tool news_summary, whatever the providers give
  ```
- An action is a `McpModuleActionInterface`, run as an extra action of the configuration (`execute(Module $module, Request $request, array $arguments)`, the right of `getRequiredAction()`).
- An action whose tool depends on the module implements `McpModuleAwareActionInterface`: `forModule(ModuleContext $context)` is called when the tool is built (its right checked), with the MCP module (its definition and its excluded fields, its module of the admin, the request, its name), and returns the action for this module (its input schema, its description: read from the form of the module, for example) or `null` when the module has nothing for it (no tool). The action returned keeps the class of the action given by the provider (the scope of the tool is decided on it): another class is an error (`\LogicException`).
- An action that only reads implements `McpReadOnlyModuleActionInterface` (nothing more to implement): the scope `mcp:read` is enough, and its tool is annotated read only (`readOnlyHint`).
- To read the entities and the form of the module as the generic tools do, use the variants of `Module\ModuleEntities` that take the module of the admin and the request: `findInModule()` (the restrictions and the rights by object of the module), `formInModule()` (`FormPage::createForm()`, method `PATCH`, without CSRF token) and `saveInModule()` (`FormPage::save()`: the events of the admin, the entity manager of the module); for a translated entity, `EntityLanguage::applyToModule()` gives the module of a language.

### Tools without module

A tool that is not based on a module (statistics, cache...) is a service implementing `Austral\McpBundle\Tool\McpToolInterface`: `getName()`, `getDescription()`, `getInputSchema()`, `getRequiredRole()` and `execute()`. The services of the application implementing it are tagged `austral.mcp.tool` automatically (autoconfiguration); in a bundle, add the tag explicitly:

```yaml
services:
  App\Mcp\StatsTool:
    tags: [ austral.mcp.tool ]
```

The tool is listed and run only for a user granted `getRequiredRole()` (a role or an attribute of a voter). A tool that only reads implements `Austral\McpBundle\Tool\McpReadOnlyToolInterface` instead (nothing more to implement): an OAuth token with the scope `mcp:read` only can use it; the other tools need `mcp:write` (see [Scopes](#scopes)). Its name (letters, digits, `_`, `-`) must not be the name of another tool. Throw `Austral\McpBundle\Exception\McpToolException` (a translation key of the domain `austral` and its parameters) to send an error to the AI; any other exception is sent as an internal error, without its details.

### Firewall

The bundle does not configure the security of the application. Add these firewalls to `config/packages/security.yaml`, before the other firewalls, and this rule at the top of `access_control` (the first rule that matches wins):

```yaml
security:
  firewalls:
    # The authorization server of OAuth: public endpoints (discovery, registration, token, revocation)
    austral_mcp_oauth:
      pattern: ^(%austral_mcp.path%/oauth/|/\.well-known/oauth-)
      security: false
    austral_mcp:
      pattern: ^%austral_mcp.path%$
      stateless: true
      provider: austral_security_user
      user_checker: austral.security.user_checker
      entry_point: austral.mcp.authentication_entry_point
      access_token:
        token_handler: austral.mcp.token_handler
        failure_handler: austral.mcp.authentication_entry_point
    # ... the other firewalls

  access_control:
    - { path: '^%austral_mcp.path%$', roles: IS_AUTHENTICATED_FULLY }
    # ... the other rules
```

`%austral_mcp.path%` is the path of the MCP server (`/mcp` by default, see [Path of the MCP server](#path-of-the-mcp-server)): the firewalls follow it when it changes. With a host of the MCP server, add `host: '%austral_mcp.host%'` to the two firewalls and to the rule (see [MCP on a subdomain](#mcp-on-a-subdomain)). The firewalls written before this parameter (`^/(mcp/oauth/|\.well-known/oauth-)`, `^/mcp$`) still work with the default path.

- `austral.mcp.token_handler` accepts the personal access tokens and, when OAuth is enabled, the OAuth access tokens issued for this MCP server (`austral.mcp.access_token_handler` accepts the personal tokens only).
- `austral.mcp.authentication_entry_point` answers 401 with the challenge of MCP: `WWW-Authenticate: Bearer resource_metadata="https://your-site/.well-known/oauth-protected-resource/mcp", scope="mcp:read mcp:write"` (`/.well-known/oauth-protected-resource<path>` with another path) (and `error="invalid_token"` for a token refused), which starts the sign-in of the clients. Without OAuth, the challenge is `Bearer`.
- The page of the consent of OAuth is a page of the admin (`<admin path>/mcp/authorize`): the firewall and the access rules of the admin protect it, nothing to add.

**Required**: restrict the hosts of the site in `config/packages/framework.yaml`. The MCP server and its authorization server compute their URLs (issuer, resource, endpoints) from the host of the request; without this option Symfony accepts any host:

```yaml
framework:
  trusted_hosts: ['^www\.example\.com$', '^example\.com$']
```

Without `framework.trusted_hosts`, **OAuth is not available**: its endpoints and discovery documents answer 404, the OAuth access tokens are refused, and a warning is logged once ("framework.trusted_hosts is not configured"). Only `localhost`, `127.0.0.1` and `::1` are accepted without it, for the development. The personal access tokens are not concerned.

OAuth is served over HTTPS only (or on a loopback host, for the development): behind a proxy that terminates HTTPS, set `framework.trusted_proxies` so that the requests are seen as secure. List **only the real proxies** in `framework.trusted_proxies` (their addresses, never `0.0.0.0/0` nor `REMOTE_ADDR` for any client): Symfony takes the client IP (used by the rate limiter of the registrations), the host and the scheme from the `X-Forwarded-*` headers of the proxies listed, so a client seen as a proxy can choose them.

## Usage

### Connect an AI

The endpoint is `https://your-site/mcp` (Streamable HTTP transport; `https://your-site<path>` with another [path](#path-of-the-mcp-server)), authenticated by a personal access token sent in the header `Authorization: Bearer <token>`. Any MCP client that can send this header can connect, e.g. Claude Code:

```bash
claude mcp add --transport http my-site https://your-site/mcp --header "Authorization: Bearer <token>"
```

With OAuth enabled, add `https://your-site/mcp` as a connector in Claude, ChatGPT or any client of MCP that supports OAuth: the client registers itself, the user logs in the admin and allows it (see [OAuth](#oauth)); **My account** shows this URL, with a button to copy it, and the steps (block **Connected applications**). A client that sends a header can use a personal token too.

The tools depend on the modules exposed and on the rights of the user. Some clients (claude.ai) keep the list of the tools they received when the connector was connected: after a change of the modules exposed (`austral_mcp.modules`) or of the rights of the user, disconnect the connector and connect it again to get the new list.

### Access tokens

```bash
php bin/console austral:mcp:token:create you@example.com --name="Claude" --days=30
php bin/console austral:mcp:token:list               # every token, or those of a user: austral:mcp:token:list you@example.com
php bin/console austral:mcp:token:revoke <id>        # id given by austral:mcp:token:list
```

- `austral:mcp:token:create <user>`: the user is given by his username, email or id. `--name` (1 to 100 characters, `MCP` by default) names the AI or the device that uses the token, `--days` sets its expiration (90 days by default, 365 at most). The token (`austral_mcp_` and 64 hexadecimal characters) is shown once: copy it.
- `austral:mcp:token:list [<user>]`: id, user (his email), name, beginning of the token, creation, expiration, last use and status (`valid`, `expired`, `revoked`).
- `austral:mcp:token:revoke <id>`: the token is refused from the next request.

An expired, revoked or unknown token is refused. The date of the last use is saved at most once a minute.

### Password forgotten or changed

| Password | Personal tokens and OAuth authorizations of the user |
|---|---|
| Reset with the link "password forgotten" (`SecurityEvents::PASSWORD_RESET` of security-bundle, in the admin or in the application) | All revoked at once, with the access tokens, the refresh tokens and the codes not used yet (`Listener\PasswordResetListener`) |
| Changed in "my account", by an administrator, by `austral:security:user` or by the code of the application | Kept |

After a password changed because it was stolen, revoke the accesses by hand: the user in **My account** (blocks **MCP tokens** and **Connected applications**), or `austral:mcp:token:list <user>` then `austral:mcp:token:revoke <id>` for his personal tokens. The accesses of a disabled user are refused, until he is enabled again.

An entity the application does not have is left out; the tables of the entities it has must exist, also when OAuth is disabled.

### Access tokens in the admin

Each user of the admin manages his own tokens in **My account** (`/me` of admin-bundle), in the block **MCP tokens** (added by `Bridge\Admin\Listener\AccountPageListener` with `AdminEvents::PAGE_RENDER`: security-bundle and admin-bundle are not changed):

- the list of his tokens: name, beginning of the token, creation, expiration, last use, state (active, expired, revoked);
- **Create a token**: a name (1 to 100 characters) and a duration in days (90 by default, 365 at most, the same rules as `austral:mcp:token:create`). The token is shown **once**, in the response of the form itself, with the URL of the MCP server and the command of Claude Code to copy; it is never stored, nor kept in the session or in a flash message, and the page is sent with `Cache-Control: no-store`;
- **Revoke**: the token is refused from the next request and stays in the list as revoked. A user revokes his own tokens only.

The forms are sent with `POST` and the CSRF token of the admin to the routes `austral_mcp_admin_token_create` (`<admin path>/me/mcp-tokens`), `austral_mcp_admin_token_revoke` (`<admin path>/me/mcp-tokens/{id}/revoke`) and `austral_mcp_admin_token_delete` (`<admin path>/me/mcp-tokens/{id}/delete`, a revoked token only) of `config/routes.yaml`, behind the firewall of the admin.

The module **MCP > MCP tokens** (`mcp/tokens`, role `ROLE_MCP_TOKENS`) lists the tokens of every user, **read only**: no creation, no change, no revocation, never the token nor its hash. Its role is not given to any group by default: only a root user sees it, until a root user gives the role to a group. The application changes or disables it as any module:

```yaml
# config/packages/austral_admin.yaml
austral_admin:
  modules:
    mcp:
      children:
        tokens: { enabled: false }
```

The templates `@AustralMcp/admin/account.html.twig` (the block of "my account") and `@AustralMcp/admin/token-created.html.twig` (the token created) are overridden in `templates/bundles/AustralMcpBundle/admin/`.

### OAuth

With `austral_mcp.oauth.enabled: true`, the bundle is the authorization server of its MCP server (OAuth 2.1, as the authorization of MCP 2026-07-28 asks): the user connects his AI with his account of the admin, without token to copy.

The paths below are those of the default [path](#path-of-the-mcp-server) `/mcp`: with another path, `/mcp` is replaced by it (e.g. `/ai/mcp/oauth/token`, `/.well-known/oauth-protected-resource/ai/mcp`).

| Endpoint | Route | What it does |
|---|---|---|
| `GET /.well-known/oauth-protected-resource/mcp` (and `/.well-known/oauth-protected-resource`) | `austral_mcp_oauth_protected_resource` | Protected resource metadata (RFC 9728): `resource` (the URL of the MCP server), `authorization_servers`, `scopes_supported` |
| `GET /.well-known/oauth-authorization-server` | `austral_mcp_oauth_authorization_server` | Metadata of the authorization server (RFC 8414): endpoints, `code_challenge_methods_supported: [S256]`, `token_endpoint_auth_methods_supported: [none]`, `authorization_response_iss_parameter_supported: true` |
| `POST /mcp/oauth/register` | `austral_mcp_oauth_register` | Dynamic Client Registration (RFC 7591), JSON, limited by client IP |
| `GET`/`POST <admin path>/mcp/authorize` | `austral_mcp_oauth_authorize` | Consent of the user, in the admin |
| `POST /mcp/oauth/token` | `austral_mcp_oauth_token` | Token endpoint, form (`application/x-www-form-urlencoded`) |
| `POST /mcp/oauth/revoke` | `austral_mcp_oauth_revoke` | Revocation (RFC 7009) |

The URLs are those of the host of the request: a site with several domains has one issuer by domain, and a token of one domain is refused on another. With `austral_mcp.host`, the issuer, the resource and the endpoints are on the host of the MCP server, the authorization endpoint (a page of the admin) on the host of the admin; `austral_mcp.host` is required with OAuth when the admin has its own host (see [MCP on a subdomain](#mcp-on-a-subdomain)). These endpoints answer 404 when OAuth is disabled, the request is not secure, or `framework.trusted_hosts` is not configured (see [Firewall](#firewall)). The discovery documents are sent with `Cache-Control: private, max-age=3600`: they depend on the host of the request and are never kept by a shared cache.

- **Clients**: public clients only (no secret, `token_endpoint_auth_method: none`), registered dynamically. Their redirect URIs must be HTTPS (or HTTP on a loopback host), without fragment, on a host of `allowed_redirect_hosts`: `claude.ai` (`https://claude.ai/api/mcp/auth_callback`), `chatgpt.com` (`https://chatgpt.com/connector_platform_oauth_redirect`), and `localhost` / `127.0.0.1` for the native clients (Claude Code). Add the hosts of the other clients (e.g. the host of the callback of Mistral) to the list, which replaces the default one; the IPv6 loopback is not in the default list (add `'[::1]'` to accept it). The registrations are limited to 20 an hour by client IP (rate limiter `austral_mcp_oauth_registration`, defined by the bundle, changed in `framework.rate_limiter`): by IPv4 address, and by /64 network for an IPv6 address.
- **Authorization**: code with PKCE `S256` only (`plain` is refused); the redirect URI must be one of the URIs of the client, exactly (the port aside for a loopback host); `resource` (RFC 8707) is the URL of the MCP server. The user not logged in goes to the login of the admin and comes back; he needs `ROLE_ADMIN_ACCESS` and a full authentication (a remembered user logs in again). The page shows the name of the application (given by the application, not verified), the host of its redirect URI (with a warning for a loopback host), the user and the scopes; the consent is a `POST` with the CSRF token of the admin. The answer gives `code`, `state` and `iss` (RFC 9207); an unknown client or a redirect URI not allowed is shown to the user, never sent to the client.
- **Tokens**: opaque random values, only their SHA-256 is stored (prefixes `austral_oat_` access token, `austral_ort_` refresh token, `austral_oac_` code). The code is used once within 60 seconds, with the same `redirect_uri` and `resource`; a second use revokes the authorization and its tokens. The access token lasts 1 hour; the refresh token 30 days from the last refresh, and rotates: each refresh gives a new one, and the reuse of an old one revokes the whole authorization (`invalid_grant`). The code and the refresh tokens of a user who is no longer active are refused (`invalid_grant`). A refresh token is given to a client registered with the grant type `refresh_token` (the default). The MCP server checks the audience of the access tokens (the URL of the MCP server on the host of the request).
- **Connect an AI from "my account"**: at the top of the block **Connected applications**, the user finds the URL of the MCP server (the resource, on the host of the MCP server with `austral_mcp.host`) in a read-only field with a button to copy it, and the steps: add a custom MCP connector in his AI (Claude, ChatGPT, Mistral…), paste the URL, log in with his account of the site and allow the access (uncheck the writing for a read-only access). A tool without OAuth uses a personal access token (block **MCP tokens**). Nothing is shown when OAuth is disabled.
- **Connected applications**: each user sees and revokes his authorizations in **My account**, block **Connected applications** (`POST` and CSRF token, route `austral_mcp_admin_application_revoke`): the application loses its tokens at once and stays listed as revoked. The module **MCP > Connected applications** (`mcp/applications`, role `ROLE_MCP_APPLICATIONS`, root only by default) lists the authorizations of every user, read only, never a code nor a token.
- **Purge**: run `php bin/console austral:mcp:oauth:purge` once a day: it deletes the codes and tokens expired, the authorizations revoked or without any token left, and the clients without authorization unused for `purge.unused_client_days` days.

The Client ID Metadata Documents (CIMD) are not supported yet: Claude and ChatGPT use the registration then.

### Scopes

The scopes restrict an OAuth token, on top of the rights of the user in the admin (never more):

| Scope | Tools |
|---|---|
| `mcp:read` | `<module>_list`, `<module>_get`, the extra actions implementing `McpReadOnlyModuleActionInterface`, the tools implementing `McpReadOnlyToolInterface` |
| `mcp:write` | Every tool, `<module>_update`, the other extra actions and the other tools without module included (it includes `mcp:read`) |

The user may grant the reading only on the page of the consent. A tool that needs a scope the token has not is not listed, and its call is answered `403` with `WWW-Authenticate: Bearer error="insufficient_scope", scope="mcp:write", resource_metadata="…"`, so that the client asks the user for more. `offline_access` is accepted (announced by the authorization server only). A personal access token has every scope.

### Tools of a module

Each MCP module gives its own tools, one by action (no generic tool taking the module as argument):

| Tool | What it does | Right of the admin module |
|---|---|---|
| `<module>_list` | The entities, page by page (`page`, `limit`: 20 by default, 100 at most), with their id and their label; `search` looks in the id and the text fields exposed by the module (of one or several lines, not the wysiwyg ones). The order is the one of the list of the admin, then the identifier. Returns `items`, `page`, `limit`, `total`, `pages`. | `list` (`ModuleAction::LIST`) |
| `<module>_get` | The fields of one entity by its `id`: `id`, `label`, `fields`. | `edit` (`ModuleAction::EDIT`), as the admin shows these fields only in the form |
| `<module>_update` | Changes some `fields` of one entity by its `id`: only the fields sent are changed, the others keep their value. Returns the entity as `<module>_get` does. | `edit` (`ModuleAction::EDIT`) |
| `<module>_<extra action>` | The extra action, of the configuration or of a provider. | The one of `getRequiredAction()` |

A tool is listed and run only when the user can access the admin (`ROLE_ADMIN_ACCESS`) and is granted its right on the module (`Module::isGranted()`, the same roles and voters as the admin). The entities are read with the queries of the admin: the restrictions of the module apply. The rights by object of admin-bundle (`objectRights`) apply too: an entity that the user does not see, or cannot edit, is "not found" for `<module>_get` and `<module>_update`. The description of `<module>_list` points to `<module>_get` only when the user has this tool (action `get` enabled and right `edit`).

`<module>_update` submits the form of the admin module (built and saved by `FormPage` of admin-bundle): its constraints validate the values, the events of the form and of the admin are dispatched, the entity manager of the module saves the entity. When the values are not valid, nothing is saved and the AI receives the errors by field.

The value of a field depends on its form type: a string for the texts, the dates (in the format of the field, given in its description) and the HTML of the wysiwyg fields; a boolean, an integer or a number; the value (or the list of values) of a choice field; the id (or the list of ids) of an entity field.

### Translated entities

When the entity of the admin module is translated (`TranslateMasterInterface`, entity-translate-bundle), the tools of the module take an optional argument `language` (the other modules do not have it). The language of the request of the MCP call says nothing about the content: the language is chosen explicitly and applied to the module of the admin (`Module::withLanguage()`, `FormPage::createForm()` sets it on the entity) and to the entity (`setCurrentLanguage()`) before anything is read or written.

- **Default language**: the language of the user of the token (`getLanguage()`) when the entity has a translation in it, else the language of its reference translation (`getTranslateReferent()`).
- `<module>_get`: `language` chooses the translation read; the result also gives `language` (the language read) and `languages` (the languages of the existing translations of the entity). A language without translation is refused.
- `<module>_update`: `language` chooses the translation changed. Only an existing translation can be changed: a language without translation is refused (error `mcp.errors.language_unavailable`, which gives the languages of the entity) and nothing is saved. After the save, the tool checks that the values were written into a saved translation of this language: otherwise it fails with an internal error, never a success.
- `<module>_list`: `language` chooses the language of the labels (an entity without a translation in it is given in its default language); each item also gives `language` and `languages`. The search does not look in the translated fields.

```json
{"name": "page_update", "arguments": {"id": "0193…", "language": "fr", "fields": {"title": "Bienvenue"}}}
```

## Security notes

- **The same rights as the admin**: the AI can do nothing that the user of the token cannot do in the admin. A tool without module declares its own role.
- **Only the exposed fields**: the fields of the form of the admin module, less `fields.exclude`; a field that is not exposed is refused by `<module>_update`. Expose only what the AI needs.
- **HTML cleaned on the server**: the HTML of a wysiwyg field is cleaned by `symfony/html-sanitizer` before the form. Only the elements of the editor are kept (`p`, `div`, `span`, `br`, `hr`, lists, links, inline formatting); the other elements are replaced by their content, `script` and `style` are removed with their content, `iframe`, `object` and `embed` are removed. The attribute `style` keeps only the CSS properties of the `tagStyles` of the field (and `text-align` on `p`, `div` and `li`), without `url()`, `expression()` or `javascript:`. The links accept `http`, `https`, `mailto`, `tel` and relative URLs, and always get `rel="noopener noreferrer"`. An HTML longer than 64 KiB (65536 bytes) is refused, never cut, as is an HTML that cannot be cleaned safely.
- **Hashed tokens**: only the SHA-256 hash of a token and its first 16 characters are stored; the token is shown once, by `austral:mcp:token:create` or in "my account" (the response of the form, `Cache-Control: no-store`, never in the session). Every token expires (365 days at most) and can be revoked; a user revokes his own tokens only in the admin. The codes and tokens of OAuth are hashed the same way.
- **Password forgotten**: a reset revokes every access of the user; a password changed does not (see "Password forgotten or changed").
- **OAuth**: available only with `framework.trusted_hosts` (or on localhost), PKCE `S256` only, public clients only, redirect URIs on the hosts allowed by the site, codes used once, rotation of the refresh tokens with detection of their reuse, audience of the access tokens checked, page of the consent not framed and not kept. Keep `allowed_redirect_hosts` short: a loopback redirect URI can be claimed by any program of the computer of the user (the page of the consent warns him).
- **No details of the server**: an internal error is logged and sent to the AI as a generic message.
- **Prompt injection**: what the AI reads through the tools (content written by visitors, imported content...) can contain instructions written for it, and the AI may follow them with the rights of the user. Expose in read only (`update: false`) the modules whose content comes from third parties, and give the tokens to users with limited rights.

## Limitations

For now:

- no session: each HTTP request carries its token and its call, the server keeps nothing between two requests;
- OAuth: no Client ID Metadata Documents (CIMD) yet, no confidential clients, no OpenID Connect;
- no tool `translate`, no draft to validate in the admin: the changes of `<module>_update` are saved as in the admin (with activity-bundle, they are recorded in the name of the user, with the source `other`);
- no creation of a translation: `<module>_update` changes only an existing translation of a translated entity;
- the modules of the admin with variants are refused;
- the files, collections, sub-forms and passwords of the form are not exposed;
- the search of `<module>_list` does not look in the translated fields.

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |

New bundle in Austral 4.0, there is no 3.x version. See the [CHANGELOG](CHANGELOG.md) and [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
