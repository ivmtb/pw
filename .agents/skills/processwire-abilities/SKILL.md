---
name: processwire-abilities
description: Workflows for the Abilities module (site/modules/Abilities), the registry of typed, permission-checked actions that are run from PHP, REST (/api/abilities/…), OpenAPI and MCP. Use when adding or changing an ability (a file in site/abilities/ or a module's abilities/ folder), giving a module an action that apps or AI clients should call, deciding between an ability and an ApiRouter endpoint, exposing an ability to MCP, or when an ability is missing, rejected (401/403/422) or fails.
---

# ProcessWire Abilities workflows

## Source of truth

- `site/modules/Abilities/AGENTS.md`: file format, every definition key, run pipeline, REST.
- `site/modules/Abilities/API.md`: PHP API (`run`, `getAbility`, `getAllowed`, `register`, hooks).
- `site/modules/Blueprint/abilities/find-items.php`: a working example in a module.
- MCP exposure: `site/modules/Mcp/AGENTS.md` and the `processwire-mcp` skill.

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## Ability or endpoint?

| Need | Use |
|---|---|
| An action that AI clients (MCP) or several channels should use, with typed input | **Ability** |
| Plain page CRUD for a front-end | JsonApi (`/api/pw/`), no code |
| Users' assistants reading/writing a content type | Template `'mcp'` setting (`processwire-mcp`), no code |
| A shaped/aggregated response for a front-end, webhooks, form posts, uploads | ApiRouter endpoint (`processwire-api-router`) |

An ability is also callable over REST (`POST /api/abilities/{ns}/{name}/run/`), so don't write a
second endpoint for the same action.

## 1. Add an ability

1. **Pick the place and name.** Site-wide: `site/abilities/{name}.php` → `site/{name}`. Owned by a
   module: `site/modules/{Module}/abilities/{name}.php` → `{module-kebab}/{name}`. Subfolders join
   with `-` (`articles/search.php` → `site/articles-search`). Lowercase kebab-case only. Files
   starting with `_` are helpers and never loaded.
2. **Write the definition** (copy the example in `AGENTS.md`). Checklist:
   - `label` and `description`: the description is what a model reads to decide when to call
     it. Say what it does, what it returns and any limits, in one or two sentences.
   - `permission`: an existing permission name (`page-view`, a module permission such as
     `shop_refund`), a list (all required), or `fn(User $user, Ability $a): bool`. Use `'public' =>
     true` only for things a guest may do. A new permission is a migration file
     (`processwire-migrations`, workflow 3); never create it in code.
   - `input`: `type: object`, a `description` per property, `required`, limits (`maxLength`,
     `maximum`), `enum` for fixed choices, `default` for optional values, and
     `additionalProperties: false` so typos are reported.
   - `annotations`: `readOnly` for reads; `destructive` for deletes or irreversible changes;
     `idempotent` when repeating has no further effect.
   - `execute`: thin. Read pages with access checks (`$page->viewable(false)`, or JsonApi's
     service methods: `findPages`, `getPageData`, `createPage`, `updatePage`). Put business logic in
     module methods or `classes/`. Return arrays/scalars. Throw `\Abilities\AbilityException` for
     expected failures (`new AbilityException('Order is closed', 'invalid_input', 422, ['order' => 'Closed'])`).
   - `mcp`: `true` to make it an MCP tool (see 4).
3. **Check it loads**: in debug mode an invalid definition throws on the next request; otherwise
   it is logged to `errors`. **Modules → Configure → Abilities** lists all abilities with their
   source.

## 2. Test an ability

From PHP, as a given user (run from the ProcessWire root; prefix `ddev exec` in ddev):

```bash
cat <<'EOF' | php index.php --at-stdin
$users->setCurrentUser($users->get('some-editor'));
$a = $modules->get('Abilities');
try { print_r($a->run('site/articles-search', ['q' => 'pw'], 'cli')); }
catch (\Abilities\AbilityException $e) { print_r($e->toArray()); }
EOF
```

Check at least: a valid call; invalid input (expect `invalid_input` with path keys); a user
without the permission (expect `forbidden`); and a guest (expect `unauthenticated` unless public).

Over REST, with a personal API key (generate one for a `zz-` test user, see `processwire-auth`):

```bash
curl -sk https://pw.ddev.site/api/abilities/?pretty=1 -H "Authorization: Bearer pwk_…"
curl -sk -X POST https://pw.ddev.site/api/abilities/site/articles-search/run/ \
  -H "Authorization: Bearer pwk_…" -H 'Content-Type: application/json' -d '{"q":"pw"}'
```

Delete test users afterwards.

## 3. Register abilities in code

Use this only when a definition depends on runtime data (as the Mcp module's content tools do
for each opted-in template). Hook after `Abilities::discover` and add `Ability` objects to
`$event->return`, or call `$abilities->register($name, $definition)` from a module's `init()`.
Example: `API.md` → Hooks.

## 4. Expose to MCP

Set `'mcp' => true`, or `'mcp' => ['name' => 'search_articles', 'title' => 'Search articles']` for a
nicer tool name (`[A-Za-z0-9_-]{1,64}`, unique). Default tool name: the ability name with `/` → `_`.
The user also needs `mcp_use`. Verify with `processwire-mcp` workflow 4.

## 5. Debug

| Symptom | Check |
|---|---|
| Ability missing from the list | File name/folder starts with `_`? Module not installed? Definition invalid (`errors` log, or exception in debug)? |
| Missing for one user only | `getAllowed()` filters by permission. A template-context permission (`hasPermission('page-edit', $template)`) only counts from roles with access to that template |
| `invalid_input` | `errors` keys are input paths; `additionalProperties: false` reports unknown keys |
| `failed` 500 | Handler threw: see the `errors` log (`Ability {name}: …`). In debug mode the real exception is thrown |
| `invalid_output` / log line about output | The result doesn't match `output`; fix the handler or the schema |
| REST 403 `Invalid or missing CSRF token` | Session requests need `X-CSRF-Token`; API-key requests don't |
| Not in the OpenAPI spec | The spec lists the abilities the viewing user may run |
