# Abilities

Registry of **abilities**: named actions with a typed input (JSON Schema), a permission and a
handler. One definition is used by every adapter:

| Adapter | How |
|---|---|
| PHP | `$modules->get('Abilities')->run('site/articles-search', ['q' => 'pw'])` (see `API.md`) |
| REST | `POST /api/abilities/{namespace}/{name}/run/` with the input as JSON body |
| OpenAPI | Each ability gets a typed `…/run/` operation at `/api/openapi/` |
| MCP | Abilities with `'mcp' => true` are tools of the Mcp module (`site/modules/Mcp/AGENTS.md`) |

Workflows (adding, testing, exposing to MCP): `processwire-abilities` skill.

## Ability files

One PHP file per ability, returning a definition array. The path is the name:

| File | Ability name |
|---|---|
| `site/abilities/contact-request.php` | `site/contact-request` |
| `site/abilities/articles/search.php` | `site/articles-search` (folders joined with `-`) |
| `site/modules/Shop/abilities/refund.php` | `shop/refund` (module name in kebab-case, like ApiRouter) |
| `_helpers.php`, `_lib/…` | never loaded (anything starting with `_` or `.`) |

Only **installed** site modules are scanned. File names are lowercase kebab-case.

```php
<?php

namespace ProcessWire;

/**
 * Ability: site/articles-search
 */
return [
	'label' => 'Search articles',                                  // required
	'description' => 'Full-text search over published articles.', // required; models read this
	'permission' => 'page-view',            // name, list of names (all required), or fn(User $user, Ability $a): bool
	// 'public' => true,                    // instead of permission: anyone, including guests
	'annotations' => ['readOnly' => true, 'idempotent' => true], // also: destructive, openWorld
	'mcp' => true,                          // or ['name' => 'search_articles', 'title' => '…']; default false
	'input' => [                            // JSON Schema, type object (default: no input)
		'type' => 'object',
		'required' => ['q'],
		'properties' => [
			'q' => ['type' => 'string', 'minLength' => 2, 'description' => 'Search words'],
			'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10],
		],
		'additionalProperties' => false,
	],
	'output' => ['type' => 'object'],       // optional JSON Schema of the result
	'execute' => function (array $input, \Abilities\Ability $ability) {
		$found = wire()->pages->find('template=article, title|body~=' . wire()->sanitizer->selectorValue($input['q']) . ", limit=$input[limit]");
		$items = [];
		foreach ($found as $page) $items[] = ['id' => $page->id, 'title' => $page->title];
		return ['items' => $items];
	},
];
```

- Unknown keys are an error. In debug mode an invalid definition throws; otherwise it is
  skipped and logged to `errors`.
- Inside the file, ProcessWire API variables (`$pages`, `$sanitizer`, …) exist while it loads.
  Inside `execute` use `wire()->pages` (or `use ($pages)`).
- `input` has its defaults applied before `execute` runs, so `$input['limit']` is always set above.
- Return arrays or scalars (JSON). For page data, prefer JsonApi's service methods
  (`site/modules/JsonApi/AGENTS.md` → "PHP API"): they apply access control and validation.
- Keep business logic in module methods or classes; the file only describes and wires it.

Code-defined abilities: `$abilities->register('shop/refund', [...])` in a module's `init()`, or a
hook after `Abilities::discover` (`$event->return` is `name => Ability`). The Mcp module adds its
content abilities that way.

## Run pipeline (`Abilities::run()`, hookable)

1. Access: `401 unauthenticated` for guests, `403 forbidden` otherwise. Superusers may run all.
2. Input validated against `input` (subset of JSON Schema: type, enum, const, properties,
   required, additionalProperties, items, min/max(Length/Items), pattern, format, oneOf/anyOf,
   default) → `422 invalid_input` with `errors` keyed by path (`items.0.id`).
3. `execute()`. `JsonApiException` keeps its status and `errors`; `WirePermissionException` → 403;
   `Wire404Exception` → 404; anything else is logged and becomes `500 failed` (rethrown in debug mode).
4. Output validated against `output` when set (logged; throws in debug mode).
5. One line in the `abilities` log (ability, caller, user, API client, outcome; never input
   values), when **Log ability calls** is on.

All errors are `\Abilities\AbilityException` with `error`, `status`, `errors` and `toArray()`.

## REST

| Method | URL | Returns |
|---|---|---|
| GET | `/api/abilities/` | `{abilities: [...], total}`: abilities the current user may run. `?category=`, `?readOnly=1`, `?mcp=1` |
| GET | `/api/abilities/{namespace}/{name}/` | One ability: name, label, description, category, input, output, annotations. 404 if missing or not allowed |
| POST | `/api/abilities/{namespace}/{name}/run/` | `{result}`, or `{success: false, error, message, errors?}` with 401/403/404/422/500 |

Auth goes through ApiRouter (session + CSRF, or `Authorization: Bearer` with a personal key or
`$config->apiKeys` key).

## Module

- `autoload: true` so OpenApi collects `getOpenApi()`; `init()` only registers `classes/`.
- Classes (namespace `Abilities`): `Ability`, `AbilityException`, `SchemaValidator`.
- Setting `logCalls` (default on). The settings page lists all registered abilities and their source.
- Requires Auth and ApiRouter.
