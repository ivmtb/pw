# Blueprint

Reference module. Every new site module copies this structure. It ships a small working
example (one field, two templates, a role, a permission, an endpoint) so each convention
below can be seen in real code.

## Structure

```
site/modules/MyModule/
├── MyModule.module.php          module class
├── MyModule.config.php          settings (MyModuleConfig extends ModuleConfig), optional
├── migrations/                  schema, one file per item, file name = name (MigrationHelper)
│   ├── fields/{name}.php
│   ├── templates/{name}.php
│   ├── roles/{name}.php
│   ├── permissions/{name}.php
│   └── afterData.php            optional hooks: beforeAssets, afterAssets, beforeData, afterData
├── api/                         ApiRouter endpoints → /api/my-module/…
│   ├── {name}.{method}.php
│   └── _openapi.php
├── abilities/                   abilities → my-module/{name} (Abilities module; MCP with 'mcp' => true)
│   └── {name}.php
├── hooks/                       hooks → my-module/{name} (AutoloadHooks module)
│   └── {name}.php
├── classes/                     namespace MyModule, autoloaded
├── AGENTS.md                    for agents: API, endpoints, schema, rules
├── README.md                    for humans: what it does, install, settings
└── API.md                       only if other code calls the module's PHP methods
```

Leave out folders the module doesn't need.

Documentation: every module has `AGENTS.md` and `README.md`; add a row for it in the root
`AGENTS.md` so agents find it. Add `API.md` (format: `wire/core/Tools/WireApiDocs/HOWTO-API.md`)
only for a public PHP API meant for other modules, since that is what `php index.php docs` and
AgentTools index. HTTP endpoints are documented in OpenAPI, not in API.md.

## Creating a module from Blueprint

Quickest: `.agents/skills/processwire-blueprint/scripts/new-module.sh MyModule "Summary"` writes the
skeleton (see the `processwire-blueprint` skill). By hand:

1. Copy the folder and rename `Blueprint` → `MyModule` in file names, class names,
   namespaces (`namespace Blueprint;`) and `getModuleInfo()`.
2. Delete the example files in `migrations/`, `api/` and `classes/`, and the example name
   constants in the module class.
3. Add schema files, then **Modules → Refresh** and install the module. MigrationHelper runs the
   module's `migrations/` before installing it.

## Module class

- `namespace ProcessWire;`, tabs, a header docblock listing files, endpoints, copyright and
  `@property` lines for settings.
- Schema names used in code are class constants written by hand (`const template_item =
  'blueprint_item';`), so a rename is one line: `MyModule::template_item`.
- `requires`: `RockMigrations` and `MigrationHelper` when the module has schema, `ApiRouter` when
  it has endpoints.
- `autoload => false`. Hooks go in `hooks/` (AutoloadHooks attaches them while the module is
  installed), ApiRouter loads the module for its endpoints.
- Register `classes/` in `init()`: `$this->wire()->classLoader->addNamespace('MyModule', __DIR__ . '/classes');`
- Put query and business logic in module methods or classes. Keep endpoint files thin.

## Schema (config migrations in `migrations/`)

All fields, templates, roles and permissions are created by migration files, never in the admin
or ad hoc in code. The same files are deployed to staging and production and migrated there.
A module's schema goes in `migrations/` (MigrationHelper module): same file format as
RockMigrations config migrations, but **the file name is the full name**, without a module
prefix. Step-by-step workflows, including exporting existing schema to files:
`processwire-migrations` skill; how the helper works: `site/modules/MigrationHelper/AGENTS.md`.

| File | Returns | Creates |
|---|---|---|
| `fields/{name}.php` | array for `$rm->setFieldData()`, `type` required | field `{name}`, e.g. `message` (PageActivityLog) |
| `templates/blueprint_item.php` | array for `$rm->setTemplateData()` | template `blueprint_item` |
| `permissions/blueprint-manage.php` | title string, or `['title' => …]` | permission `blueprint-manage` |

Rules:

- **Modules define permissions, never roles.** Roles are the project's job titles, in
  `site/RockMigrations/roles/` (`editor.php`, `sales.php`), which list the modules'
  permissions. A module's template access follows its permission: `migrations/afterData.php`
  gives every role with the permission access to the module's templates and takes edit/create
  away from roles that lost it (see Blueprint's `afterData.php`). Exceptions are framework
  roles with logic or app access attached (Cms `website-admin`/`website-editor`, `cms-user`,
  Framework `office-user`, `administrator`, the `*-ai-agent` markers): a feature module doesn't
  add roles. The Framework `administrator` role gets a new module's permissions and template
  access automatically; add `'noAdministrator' => 1` to a template that must stay
  superuser-only.

- **Fields are generic and reused.** A field is a building block named for what it holds
  (`summary`, `message`, `email`, `phone`, `price`, `due_date`) and used by every template that
  needs it, not one prefixed copy per module (`invoice_email`, `customer_email`). What differs
  per template (label, description, notes, required, rows, columnWidth) is set in the
  template's `'fields'` list (field context): `'summary' => ['description' => '…']`.
- **Specific only when it belongs to one module.** Give a field or template a specific name
  only when it means something in that module alone and nothing else would reuse it
  (`activity_entry`, `invoice_number`). Templates are usually specific, fields rarely.
  Permissions and roles are specific (`blueprint-manage`).
- **Use a field that exists before defining one.** Blueprint has no field file: its template
  uses the shared `summary` (`site/modules/Framework/migrations/fields/summary.php`). A reusable module
  defines the generic fields it needs (PageActivityLog defines `message`) so it works in any
  project.
- **Two modules may define the same field or template.** It is created once; one file owns it
  (a `site/RockMigrations/` file, else the module that created it, else the first module
  alphabetically) and the others are skipped, with a warning in the migration log when a
  field's `type` differs. Keep shared definitions identical.
- **Naming:** fields and templates use underscores (`related_items.php`; field names allow
  `[a-z0-9_]` only), permissions and roles use hyphens like ProcessWire's own (`page-edit`).
- **Never set `'name'`** in an item file. The file name is the name.
- **Renames:** rename the file and add `'renamedFrom' => 'old_name'` to it; the existing item
  is renamed on the next migration and keeps its data, ids and access.
- **Reference by name** in migration files (`'summary'`), by class constant in PHP
  code (`Blueprint::field_summary`, `Blueprint::template_item`, `Blueprint::permission_manage`).
- `RockMigrations/` (prefixed names) still works and can sit next to `migrations/`; use one of
  them per module.
- **Circular references are fine** (`childTemplates` ↔ `parentTemplates`): all items are created
  first, settings are applied in a second pass.
- **Changes are additive.** Deleting a file deletes nothing, and removing a permission from a role
  file does not remove it from the role. Delete or revoke explicitly in `afterData.php`
  (`$rm->deleteField()`, `$rm->deleteTemplate()`, `$rm->removePermissionFromRole()`).
- **Template access** goes in `afterData.php` with `$rm->setTemplateAccess($template, $role, 'view, edit, create, add')`.
- **Pages the schema needs** (e.g. a parent for a page reference field) go in `afterAssets.php`.
- Hook files run on every migration: keep them idempotent. Get RM with `$rm = rockmigrations();`.
- Headless: templates have no template file.
- Migrations run on Modules → Refresh, on module install, on change when `$config->debug` is on,
  and on deploy with `php site/modules/RockMigrations/migrate.php`.

## Endpoints (ApiRouter)

`api/items.get.php` → `GET /api/blueprint/items/`. See `site/modules/ApiRouter/AGENTS.md`.

- The **first docblock must come right after `namespace`**, before any `use`. Its first line is
  the OpenAPI summary, the rest the description.
- Document responses, parameters and bodies in `api/_openapi.php`, keyed by path without method.
- `$apiModule` is the module instance. Return arrays. Use `$page->viewable(false)` per page.
- Access is controlled by roles, permissions and template access, not checks in the endpoint.

## Abilities and MCP

An action that apps or AI clients should call through several channels (PHP, REST, MCP) is an
ability: `abilities/find-items.php` → `blueprint/find-items`. See
`site/modules/Abilities/AGENTS.md`. To let site users work on a template's pages through MCP,
add `'mcp' => ['find', 'get', 'create', 'update', 'trash']` (any subset) to the template's
migration file, as `migrations/templates/blueprint_item.php` does. See `site/modules/Mcp/AGENTS.md`.

## Hooks

`hooks/log-new-items.php` → `blueprint/log-new-items`, attached by the AutoloadHooks module. One
hook per file returning `['hook' => 'Pages::added(template=…)', 'handler' => function (HookEvent $event) {…}]`,
optional `type`, `priority`, `when`. See `site/modules/AutoloadHooks/AGENTS.md`.

## Example in this module

| Item | Name | Notes |
|---|---|---|
| Field | `summary` | the site's shared field, not defined here; description set per template (field context) |
| Template | `blueprint_items` | container, children: `blueprint_item` |
| Template | `blueprint_item` | `title`, `summary`, parent: `blueprint_items` |
| Permission | `blueprint-manage` | projects add it to their own roles; no role ships with the module |
| Access | both templates | `guest`: view. Every role with `blueprint-manage`: view, edit, create/add (`afterData.php`) |
| Endpoint | `GET /api/blueprint/items/` | `{items: [{id, title, summary, created}], total}` |
| Setting | `itemsLimit` (default 20) | max items returned |
| Hook | `blueprint/log-new-items` | after `Pages::added` for `blueprint_item`: line in the `blueprint` log |
| Ability | `blueprint/find-items` | read-only, `page-view`, exposed to MCP as `blueprint_find-items` |
| MCP | `blueprint_item` | `'mcp'`: all five operations → `find_blueprint_item`, `create_blueprint_item`, … |

`Blueprint::findItems()` returns the items as a `PageArray`. `\Blueprint\ItemMapper::toArray($page)`
maps one item to its API array.
