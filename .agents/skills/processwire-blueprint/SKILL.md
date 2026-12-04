---
name: processwire-blueprint
description: Workflows for creating and growing site modules with the Blueprint structure (site/modules/Blueprint), the reference every module in this headless ProcessWire site follows. Use when creating a new site module, deciding where a feature's code goes (schema, endpoints, abilities, hooks, classes, settings), adding one of those parts to an existing module, writing a module's AGENTS.md/README.md, or checking that a module follows the conventions before it ships.
---

# ProcessWire site modules (Blueprint)

## Source of truth

- `site/modules/Blueprint/AGENTS.md`: the structure and every convention (module class, schema,
  endpoints, abilities, hooks, docs).
- `site/modules/Blueprint/`: a small working module with one example of each part.
- Root `CLAUDE.md` / `AGENTS.md`: the headless rules and the module table.

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## What goes where

| Part | Location | Name / URL | Skill |
|---|---|---|---|
| Fields, templates, roles, permissions, access | `migrations/{fields,templates,roles,permissions}/{name}.php`, `afterData.php` | file name = name (global, no prefix), constant `MyModule::field_name` written in the class | `processwire-migrations` |
| HTTP endpoint for a front-end | `api/{name}.{method}.php` + `api/_openapi.php` | `/api/{module-kebab}/{name}/` | `processwire-api-router`, `processwire-openapi` |
| Action for AI clients / several channels | `abilities/{name}.php` | `{module-kebab}/{name}` | `processwire-abilities`, `processwire-mcp` |
| Hook | `hooks/{name}.php` | `{module-kebab}/{name}` | `processwire-autoload-hooks` |
| PHP classes | `classes/{Class}.php` | `\MyModule\Class` | |
| Settings | `MyModule.config.php` (`MyModuleConfig extends ModuleConfig`) | `$modules->get('MyModule')->setting` | |
| Business logic | Module methods or `classes/` | | |

`ProjectTracking` → kebab `project-tracking` (URLs, abilities, hooks). Schema names are not
prefixed. Fields are generic and reused across templates (`summary`, `message`, `due_date`),
with per-template label/description in field context; templates, permissions and roles are
specific (`project`, `project-manage`); a field gets a specific name only when it belongs to
this module alone. Site-wide things that no module owns go in `site/RockMigrations/`,
`site/api/`, `site/abilities/`, `site/hooks/` instead.

Don't create: template files, markup, CSS/JS, `Page::render` hooks, or schema in the admin.

## 1. Create a module

1. **Scaffold** (from the ProcessWire root):

   ```bash
   .agents/skills/processwire-blueprint/scripts/new-module.sh ProjectTracking "Tracks projects and time entries"
   ```

   It writes `site/modules/ProjectTracking/` with the module class (`autoload => false`,
   `requires` RockMigrations and MigrationHelper, `classes/` namespace registered), an empty
   `migrations/` and `AGENTS.md`/`README.md` stubs. It does not install anything.
2. **Add the parts** the feature needs (workflow 2), schema first.
3. **Install** (prefix `ddev exec` in ddev):

   ```bash
   echo '$modules->refresh(); $modules->install("ProjectTracking"); echo "ok\n";' | php index.php --at-stdin
   ```

   MigrationHelper runs the module's `migrations/` before install.
4. **Document** (workflow 3) and **check** (workflow 4).

To copy Blueprint by hand instead, follow "Creating a module from Blueprint" in its `AGENTS.md`.

## 2. Add a part to a module

Copy the matching Blueprint file, then follow the part's skill:

| Part | Copy from Blueprint | Also do |
|---|---|---|
| Field / template / permission | `PageActivityLog/migrations/fields/message.php` (Blueprint reuses the site's `summary`), `templates/blueprint_item.php`, `permissions/blueprint-manage.php` | Name the file with the full name. **No role files:** template access follows the permission in `migrations/afterData.php` (copy Blueprint's). Add a class constant for names used in code |
| Endpoint | `api/items.get.php`, `api/_openapi.php` | Add `'ApiRouter'` to `requires`. Docblock right after `namespace`; responses in `_openapi.php` |
| Ability | `abilities/find-items.php` | Nothing else: Abilities finds it while the module is installed |
| Hook | `hooks/log-new-items.php` | Refresh modules. Keep the module `autoload => false` |
| Class | `classes/ItemMapper.php` | `namespace MyModule;`. Already autoloaded by `init()` |
| Settings | `Blueprint.config.php` | `@property` lines in the module docblock; add `ConfigurableModule` to the class |

After adding schema or hooks, refresh modules (`$modules->refresh()`). Bump `version` in
`getModuleInfo()` when the module changes.

## 3. Document the module

- `AGENTS.md` (agents): what the module does, schema table (item, name, notes), endpoints,
  abilities, hooks, settings, rules. Mirror the "Example in this module" table in Blueprint's.
- `README.md` (humans): what it does, install, settings. No implementation detail.
- `API.md` only when other modules call its PHP methods (format: `wire/core/Tools/WireApiDocs/HOWTO-API.md`).
- Module class docblock: files, endpoints, copyright year, `@property` per setting.
- Add a row to the module table in the root `AGENTS.md` ("Headless architecture").

## 4. Checklist before shipping

- [ ] `namespace ProcessWire;`, tabs, docblock with current copyright year.
- [ ] `autoload => false` (hooks are in `hooks/`); `requires` lists RockMigrations + MigrationHelper / ApiRouter / Abilities as used.
- [ ] All schema in `migrations/`, file name = name; existing generic fields reused (field context for per-template settings), specific names only for module-only items, underscores for fields/templates, hyphens for permissions/roles, no `'name'` key; code uses class constants.
- [ ] Access through roles, permissions and template access, not checks in endpoints/abilities/hooks.
- [ ] Endpoints return arrays, use `$page->viewable(false)`, are documented in `_openapi.php`.
- [ ] Thin endpoint/ability/hook files; logic in module methods or `classes/`.
- [ ] Example files from Blueprint removed or renamed; no `blueprint` left: `grep -ri blueprint site/modules/MyModule`.
- [ ] `AGENTS.md`, `README.md` and the root `AGENTS.md` row are written.
- [ ] Installs cleanly on a fresh refresh; endpoints, abilities and hooks show up in their
      module's settings page (ApiRouter, Abilities, AutoloadHooks).

## 5. Remove a module

Uninstall it (`$modules->uninstall('MyModule')`), then delete the folder and refresh. Its schema
stays (migrations are additive): delete fields, templates, roles and permissions explicitly
(`processwire-migrations`, removals) if they should go too.
