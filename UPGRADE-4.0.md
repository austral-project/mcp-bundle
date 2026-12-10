# Upgrade to 4.0

`austral/mcp-bundle` is new in Austral 4.0: there is no 3.x version to upgrade from, nothing to migrate.

## Requirements

- PHP 8.4 minimum
- Symfony 7.4, with SecurityBundle
- Doctrine ORM 3
- `austral/admin-bundle`, `austral/form-bundle`, `austral/security-bundle` and `austral/entity-bundle` 4.0

## Installation in an application upgraded from Austral 3.1

```diff
+ "austral/mcp-bundle": "^4.0"
```

1. Register the bundle in `config/bundles.php` if you do not use Symfony Flex, and import the route `@AustralMcpBundle/config/routes.yaml`.
2. Create the entities `McpAccessToken`, `McpOAuthClient`, `McpOAuthAuthorization`, `McpOAuthCode` and `McpOAuthToken` of `App\Entity\Austral\McpBundle` from the skeletons of `src/Skeleton/Entity/`.
3. Create the tables: `doctrine:migrations:diff`, then `doctrine:migrations:migrate`.
4. Set `framework.trusted_hosts` (required), add the firewalls `austral_mcp_oauth` and `austral_mcp` and the `access_control` rule to `security.yaml` (see the README).
5. Declare the modules exposed to the AI in `config/packages/austral_mcp.yaml`: none is exposed by default. Enable OAuth for the connectors of the AI with `austral_mcp.oauth.enabled: true` (disabled by default), and run `austral:mcp:oauth:purge` once a day.
