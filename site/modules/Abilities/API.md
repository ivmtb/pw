# Abilities

Registry of abilities: named actions with typed input (JSON Schema), a permission and a
handler. Other modules define abilities as files (`abilities/` folder) or register them in
code, and run them through this module so access checks, input validation and logging always
apply. The module is autoloaded.

```php
/** @var Abilities $abilities */
$abilities = $modules->get('Abilities');
$result = $abilities->run('site/articles-search', ['q' => 'processwire']);
```

Ability file format and REST endpoints: `site/modules/Abilities/AGENTS.md`.

## Methods

| Method | Returns | Description |
|---|---|---|
| `run(Ability\|string $ability, array $input = [], string $via = 'php')` | `mixed` | Run as the current user: access → input validation and defaults → handler → output validation → log. Throws `\Abilities\AbilityException`. Hookable |
| `getAbility(string $name)` | `?Ability` | Ability by name, regardless of access |
| `hasAbility(string $name)` | `bool` | Whether it exists |
| `getAll()` | `array<string, Ability>` | All abilities by name, sorted |
| `getAllowed(?User $user = null, array $filter = [])` | `array<string, Ability>` | Abilities the user may run. Filter keys: `mcp`, `readOnly` (bool), `category` (string) |
| `register(string $name, array $definition)` | `Ability` | Add or replace an ability in code. Throws `WireException` for invalid definitions |
| `getSources()` | `array` | Folders scanned for ability files: `[['dir' => …, 'namespace' => …]]`. Hookable |
| `discover()` | `array<string, Ability>` | Loads all abilities (once per request). Hook after to add or remove |
| `namespaceOf(string $moduleName)` | `string` | Static. `ProjectTracking` → `project-tracking` |

## Ability (`\Abilities\Ability`)

Read-only properties: `name`, `label`, `description`, `category` (default: the namespace),
`inputSchema`, `outputSchema` (`?array`), `annotations` (`readOnly`, `destructive`,
`idempotent`, `openWorld` → bool), `mcp` (`false` or options array), `source` (file path or
`code`).

| Method | Returns | Description |
|---|---|---|
| `isAllowed(?User $user = null)` | `bool` | Permission check only (no input validation) |
| `isPublic()` | `bool` | Defined with `'public' => true` |
| `toArray()` | `array` | Description for clients (name, label, description, category, input, output, annotations) |

## AbilityException (`\Abilities\AbilityException`)

| Property | Description |
|---|---|
| `error` | `not_found`, `unauthenticated`, `forbidden`, `invalid_input`, `invalid_output`, `failed` |
| `status` | HTTP status: 404, 401, 403, 422, 500 |
| `errors` | `path => message` for `invalid_input` |

`toArray()` returns `['error' => …, 'message' => …, 'errors' => …]`.

```php
use Abilities\AbilityException;

try {
	$items = $abilities->run('shop/refund', ['order' => 1042, 'amount' => 20.5]);
} catch (AbilityException $e) {
	if ($e->error === 'invalid_input') print_r($e->errors); // ['amount' => 'Must be at most 10']
}
```

## SchemaValidator (`\Abilities\SchemaValidator`)

`SchemaValidator::validate(mixed &$value, array $schema, string $path = ''): array` validates a
decoded JSON value and fills in defaults; it returns `path => message` errors.
`SchemaValidator::toJson(array $schema): array` makes a schema encode correctly (empty
`properties` as `{}`).

## Hooks

```php
// Add abilities in code
$wire->addHookAfter('Abilities::discover', function (HookEvent $e) {
	$list = $e->return;
	$list['site/ping'] = $e->wire(new \Abilities\Ability('site/ping', [
		'label' => 'Ping', 'description' => 'Returns pong', 'public' => true,
		'execute' => fn() => 'pong',
	]));
	$e->return = $list;
});

// Audit every run
$wire->addHookAfter('Abilities::run', function (HookEvent $e) { /* $e->arguments(0), $e->return */ });
```

Source: `site/modules/Abilities/Abilities.module.php`, `classes/`.
