# MigrationHelper

Config migrations in a module's `migrations/` folder, with names that are **not prefixed**.
Same folders, file format and hook files as RockMigrations config migrations, but the file
name is the full, global name of the item:

| File | Creates |
|---|---|
| `site/modules/Shop/RockMigrations/fields/price.php` | field `shop_price` (RockMigrations) |
| `site/modules/Shop/migrations/fields/price.php` | field `price` (this module) |
| `site/modules/Shop/migrations/templates/product.php` | template `product` |
| `site/modules/Shop/migrations/permissions/shop-manage.php` | permission `shop-manage` |
| `site/modules/Shop/migrations/roles/shop-editor.php` | role `shop-editor` |

`site/RockMigrations/` (site schema, never prefixed) and a module's `RockMigrations/` keep
working; a module may have both folders. New modules use `migrations/` (see
`site/modules/Blueprint/AGENTS.md`). Workflows: `processwire-migrations` skill.

## Files

```
site/modules/MigrationHelper/
├── MigrationHelper.module.php   discovery, ownership, create and migrate
└── RockMigrations/
    ├── afterAssets.php          runs migrateAssets() inside RockMigrations' run
    └── beforeData.php           runs migrateData() inside RockMigrations' run
```

Autoload, `requires` RockMigrations. Modules with a `migrations/` folder list
`'MigrationHelper'` in their `requires`.

## Folder format

| File | Returns |
|---|---|
| `fields/{name}.php` | array for `$rm->setFieldData()`, `'type'` required (`'text*Language'` works) |
| `templates/{name}.php` | array for `$rm->setTemplateData()` (`[]` allowed) |
| `permissions/{name}.php` | title string, or `['title' => …, 'renamedFrom' => …]` |
| `roles/{name}.php` | list of permission names (`[]` allowed), plus optional `'renamedFrom'` |
| `beforeAssets.php`, `afterAssets.php`, `beforeData.php`, `afterData.php` | hook code |

- Only `*.php` directly in each type folder; files starting with `.` or `_` are skipped.
- Never set `'name'`: the file name is the name.
- Fields are generic and reused across templates (`summary`, `message`); per-template
  differences go in the template's field context. Specific names only for items that belong to
  one module alone (see Blueprint's AGENTS.md).
- Fields and templates use underscores, permissions and roles hyphens (`page-edit` style).
- `'renamedFrom' => 'old_name'` (string or list) in any item file: if the new name doesn't exist
  yet and an old one does, the item is renamed (a template's fieldgroup too) before anything
  is created. It keeps its id, data, access and role assignments. The key is removed before
  settings are applied.

## Ownership (same name in several files)

Names are global, so several files may define the same item, e.g. two modules that both need
`email`. The item is created once and one file sets it up:

1. a `site/RockMigrations/` file or an installed module's `RockMigrations/` file producing the
   same name;
2. else the module that created the existing field or template (its `tags`), so a module
   added later never takes over;
3. else the first module alphabetically.

Every other definition is skipped and logged (`Skip fields email (…): defined by …`), with a
`WARNING` line when a skipped field's `type` differs from the owner's. Only installed modules
count: when the owner is uninstalled, the next definition takes over on the next run.

## Run order

RockMigrations runs the helper's hook files, so everything happens in one run, on the same
triggers (`migrate.php`, Modules → Refresh, a changed watched file):

1. RockMigrations `beforeAssets` hooks, RockMigrations creates its items
2. `afterAssets` (RockMigrations stage) → **`migrateAssets()`**: `migrations/*/beforeAssets.php`,
   renames, create owned items (name, type and tag only), `migrations/*/afterAssets.php`
3. `beforeData` (RockMigrations stage) → **`migrateData()`**: `migrations/*/beforeData.php`,
   settings of owned items, `migrations/*/afterData.php`
4. RockMigrations applies its items' settings, RockMigrations `afterData` hooks

Items reference each other freely across both kinds of folders. Hook files run in module order.

Change detection: `init()` registers every `migrations/` folder of installed modules with
`$rm->watch($dir, false)`, so a change triggers a run but RockMigrations never runs these files
itself (it would prefix the names).

Module install: a `Modules::install` before-hook (after RockMigrations' own) runs both passes
for that module's `migrations/` only, so its schema exists before `___install()`.

## PHP API

```php
$helper = $modules->get('MigrationHelper');
$helper->getDefinitions();                       // every definition with owner/warning
$helper->getDefinitions('Shop');                 // one module's definitions
$helper->definitionFile('templates', 'product'); // owning migrations/ file or null
$helper->getSources();                           // ['Module' => '/path/migrations', …]
```

`Mcp` uses `definitionFile()` to show where a template's `mcp` setting lives.

## Rules

- Don't patch RockMigrations for this; everything goes through its public methods
  (`createField`, `setFieldData`, `createTemplate`, `setTemplateData`, `createPermission`,
  `createRole`, `setRolePermissions`, `renameField`).
- Changes stay additive, as in RockMigrations: deleting a file deletes nothing. Delete in a
  hook file (`$rm->deleteField()`).
- Deploy: the helper must be installed before a run, or `migrations/` folders are ignored
  (`MigrationHelper: create assets` missing from the log).
