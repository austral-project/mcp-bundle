# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

First version of `austral/mcp-bundle`: the MCP server of the site, the AI of the user reads and changes the content through the modules of the admin, with the same rights.

### Added

- MCP server built on `mcp/sdk` (`Server\McpServerFactory`): tools only, without session, a server built for each request; `tools/list` and `tools/call` served by `Server\Handler\ListToolsRequestHandler` and `Server\Handler\CallToolRequestHandler` (arguments checked against the input schema, errors of the tools translated, internal errors logged and sent without their details).
- `Controller\McpController`, route `austral_mcp` (`/mcp`, `config/routes.yaml`): Streamable HTTP transport through the PSR-7 bridge, a streamed answer stays streamed; a request without a fully authenticated user is refused (401, JSON-RPC error, `WWW-Authenticate: Bearer`); CORS without any other origin and protection against DNS rebinding (same origin only).
- Configuration `austral_mcp`: `modules` (`admin_module`, `description`, `actions` `list`/`get`/`update`, `fields.exclude`, `fields.descriptions`, `extra_actions`) and `entities` (`access_token`). No module is exposed by default.
- `DependencyInjection\Compiler\McpModulePass`: checks at the compilation of the container that each MCP module references an existing module of entities of the admin without variants, that the extra actions are services or classes implementing `McpModuleActionInterface`, that the names of the tools are valid and unique, and that the services tagged `austral.mcp.tool` implement `McpToolInterface`.
- Tools of the MCP modules (`Module\ModuleToolFactory`), one by module and by action: `<module>_list` (`Module\Action\ListAction`: pagination, simple search in the id and the text fields, right `list`), `<module>_get` (`Module\Action\GetAction`: the exposed fields of an entity, right `edit`), `<module>_update` (`Module\Action\UpdateAction`: partial update through the form of the admin module, its validation and its save, right `edit`); never without `ROLE_ADMIN_ACCESS`.
- Translated entities (`TranslateMasterInterface`): optional argument `language` of `<module>_list`, `<module>_get` and `<module>_update` for the translated modules only (`Module\EntityLanguage`), by default the language of the user when the entity has a translation in it, else its reference translation; applied explicitly to the module of the admin (`Module::withLanguage()`) and to the entity before reading or writing; `<module>_get` gives the language read and the languages of the entity; `<module>_update` refuses a language without translation (nothing saved) and fails with an internal error if the values were not written into a saved translation (the language of the request no longer leads to a translation made in memory and lost).
- `Module\Action\McpModuleActionInterface`: extra actions of a module, exposed as `<module>_<name>`, run when the action of the admin module they need is granted.
- `Tool\McpToolInterface` and the tag `austral.mcp.tool` (autoconfigured for the services of the application): tools without module, run when their role is granted. `Tool\ToolRegistry` (`kernel.reset`): the tools granted to the user, built at their first use.
- `Module\ModuleEntities`: the entities of a module read with `EntityQuery` (the restrictions of the module apply) and the form of the admin module built and saved by `FormPage::createForm()` and `FormPage::save()` of admin-bundle (method `PATCH`, without CSRF token).
- `Schema\FieldSchemaFactory` and `Schema\ExposedField`: JSON Schema of the fields of the form of the admin module (texts, HTML of the wysiwyg fields, booleans, integers, numbers, dates, choices, entities), described from their label, their help, their option `mcp_description` (form-bundle) and `fields.descriptions`; the files, collections, sub-forms and passwords are not exposed.
- `Sanitizer\WysiwygSanitizer` and `Sanitizer\StyleAttributeSanitizer`: the HTML of the wysiwyg fields cleaned on the server with `symfony/html-sanitizer` (elements of the editor only, `script` and `style` removed with their content, `style` restricted to the `tagStyles` of the field, `rel="noopener noreferrer"` forced on the links, HTML longer than 64 KiB refused, never cut).
- Personal access tokens: `McpAccessToken` entity (mapped superclass), its interface, its repository, its entity manager and the skeleton `App\Entity\Austral\McpBundle\McpAccessToken` (table `austral_mcp_access_token`); only the SHA-256 hash of the token and its beginning are stored.
- `Security\AccessTokenGenerator` (`random_bytes`, prefix `austral_mcp_`) and `Security\AccessTokenHandler` (`austral.mcp.access_token_handler`), the token handler of the authenticator `access_token` of the firewall of the application: unknown, revoked or expired tokens refused, the user is the one of the token.
- Commands `austral:mcp:token:create` (token shown once, `--name`, `--days`), `austral:mcp:token:list` and `austral:mcp:token:revoke`.
- Translations `austral.en.yaml` / `austral.fr.yaml` (domain `austral`, keys `mcp.*`): the texts given to the AI.
- Tests of the configuration, of the compiler pass, of the container, of the schemas, of the tools, of the HTML cleaning, of the access tokens, of the commands and of the controller.
