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
- Symfony 7.4, with SecurityBundle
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

The Flex recipe adds `config/packages/austral_mcp.yaml`, the route `config/routes/austral_mcp.yaml` (endpoint `/mcp`) and the entity `App\Entity\Austral\McpBundle\McpAccessToken` (table `austral_mcp_access_token`). Without Flex, create the entity from the skeleton `src/Skeleton/Entity/McpAccessToken.php` and import the route:

```yaml
# config/routes/austral_mcp.yaml
austral_mcp:
  resource: '@AustralMcpBundle/config/routes.yaml'
```

Create the table of the access tokens:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Protect the endpoint (see [Firewall](#firewall)), expose the modules (see [Configuration](#configuration)), then create a token for a user:

```bash
php bin/console austral:mcp:token:create you@example.com --name="Claude"
```

## Configuration

Nothing is exposed until it is declared. Each MCP module is based on a module of the admin: the AI reads and changes the fields of its form, with the rights of the user in the admin.

```yaml
# config/packages/austral_mcp.yaml
austral_mcp:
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
  entities:
    access_token: App\Entity\Austral\McpBundle\McpAccessToken   # the default
```

- **Name of a module**: letters, digits, `_` and `-`. It is the prefix of its tools (`<module>_<action>`); a tool name is 128 characters at most and two modules cannot give the same tool name.
- **`admin_module`**: the path of the module of the admin, never its keyname. It is checked when the container is compiled: an unknown module fails with `The MCP module "news" references the admin module "...", which does not exist.` The module must be a module of entities (an Admin class and an entity manager); a module with variants is refused.
- **`description`** and **`fields.descriptions`**: given to the AI as they are, or translated when they are translation keys (domain `austral`).
- **`fields.exclude`**: names of the fields of the form of the admin module.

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

An extra action is exposed as the tool `<module>_<name>` (lowercase name, not `list`, `get` or `update`). It is a service, or a class without arguments registered by the bundle, implementing `Austral\McpBundle\Module\Action\McpModuleActionInterface`. It is listed and run only when the user is granted the action of the admin module it needs:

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
    return 'Published.';
  }
}
```

### Tools without module

A tool that is not based on a module (statistics, cache...) is a service implementing `Austral\McpBundle\Tool\McpToolInterface`: `getName()`, `getDescription()`, `getInputSchema()`, `getRequiredRole()` and `execute()`. The services of the application implementing it are tagged `austral.mcp.tool` automatically (autoconfiguration); in a bundle, add the tag explicitly:

```yaml
services:
  App\Mcp\StatsTool:
    tags: [ austral.mcp.tool ]
```

The tool is listed and run only for a user granted `getRequiredRole()` (a role or an attribute of a voter). Its name (letters, digits, `_`, `-`) must not be the name of another tool. Throw `Austral\McpBundle\Exception\McpToolException` (a translation key of the domain `austral` and its parameters) to send an error to the AI; any other exception is sent as an internal error, without its details.

### Firewall

The bundle does not configure the security of the application. Add this firewall to `config/packages/security.yaml`, before the other firewalls, and this rule at the top of `access_control` (the first rule that matches wins):

```yaml
security:
  firewalls:
    austral_mcp:
      pattern: ^/mcp$
      stateless: true
      provider: austral_security_user
      user_checker: austral.security.user_checker
      access_token:
        token_handler: austral.mcp.access_token_handler
    # ... the other firewalls

  access_control:
    - { path: ^/mcp$, roles: IS_AUTHENTICATED_FULLY }
    # ... the other rules
```

The MCP server does not check the host of the request: restrict the hosts of the site in `config/packages/framework.yaml`, without which Symfony accepts any host:

```yaml
framework:
  trusted_hosts: ['^www\.example\.com$', '^example\.com$']
```

## Usage

### Connect an AI

The endpoint is `https://your-site/mcp` (Streamable HTTP transport), authenticated by a personal access token sent in the header `Authorization: Bearer <token>`. Any MCP client that can send this header can connect, e.g. Claude Code:

```bash
claude mcp add --transport http my-site https://your-site/mcp --header "Authorization: Bearer <token>"
```

For another client (Claude, ChatGPT...), give the URL and the header in the settings of its connector. The clients that only offer OAuth cannot connect for now (see [Limitations](#limitations)).

### Access tokens

```bash
php bin/console austral:mcp:token:create you@example.com --name="Claude" --days=30
php bin/console austral:mcp:token:list               # every token, or those of a user: austral:mcp:token:list you@example.com
php bin/console austral:mcp:token:revoke <id>        # id given by austral:mcp:token:list
```

- `austral:mcp:token:create <user>`: the user is given by his username, email or id. `--name` (1 to 100 characters, `MCP` by default) names the AI or the device that uses the token, `--days` sets its expiration (90 days by default, 365 at most). The token (`austral_mcp_` and 64 hexadecimal characters) is shown once: copy it.
- `austral:mcp:token:list [<user>]`: id, user, name, beginning of the token, creation, expiration, last use and status (`valid`, `expired`, `revoked`).
- `austral:mcp:token:revoke <id>`: the token is refused from the next request.

An expired, revoked or unknown token is refused. The date of the last use is saved at most once a minute.

### Tools of a module

Each MCP module gives its own tools, one by action (no generic tool taking the module as argument):

| Tool | What it does | Right of the admin module |
|---|---|---|
| `<module>_list` | The entities, page by page (`page`, `limit`: 20 by default, 100 at most), with their id and their label; `search` looks in the id and the text fields of one line exposed by the module. Returns `items`, `page`, `limit`, `total`, `pages`. | `list` (`ModuleAction::LIST`) |
| `<module>_get` | The fields of one entity by its `id`: `id`, `label`, `fields`. | `edit` (`ModuleAction::EDIT`), as the admin shows these fields only in the form |
| `<module>_update` | Changes some `fields` of one entity by its `id`: only the fields sent are changed, the others keep their value. Returns the entity as `<module>_get` does. | `edit` (`ModuleAction::EDIT`) |
| `<module>_<extra action>` | The extra action. | The one of `getRequiredAction()` |

A tool is listed and run only when the user can access the admin (`ROLE_ADMIN_ACCESS`) and is granted its right on the module (`Module::isGranted()`, the same roles and voters as the admin). The entities are read with the queries of the admin: the restrictions of the module apply.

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
- **Hashed tokens**: only the SHA-256 hash of a token and its first 16 characters are stored; the token is shown once, by `austral:mcp:token:create`. Every token expires (365 days at most) and can be revoked.
- **No details of the server**: an internal error is logged and sent to the AI as a generic message.
- **Prompt injection**: what the AI reads through the tools (content written by visitors, imported content...) can contain instructions written for it, and the AI may follow them with the rights of the user. Expose in read only (`update: false`) the modules whose content comes from third parties, and give the tokens to users with limited rights.

## Limitations

For now:

- no session: each HTTP request carries its token and its call, the server keeps nothing between two requests;
- no OAuth: the clients that only offer OAuth cannot connect;
- no tool `translate`, no journal of the actions of the AI, no draft to validate in the admin: the changes of `<module>_update` are saved as in the admin;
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
