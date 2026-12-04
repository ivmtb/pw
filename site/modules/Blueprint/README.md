# Blueprint

A reference module for this headless ProcessWire site. When you build a new module, copy this
one so that every module has the same structure. Agents follow `AGENTS.md`, which has the full
rules.

## What's inside

| Path | Purpose |
|---|---|
| `Blueprint.module.php` | Module class |
| `Blueprint.config.php` | Module settings (Modules → Configure → Blueprint) |
| `migrations/` | Schema, one file per field, template, role and permission (MigrationHelper) |
| `api/` | API endpoints, served at `/api/blueprint/…` and documented at `/api/openapi/ui/` |
| `hooks/` | Hooks, one per file, attached by the AutoloadHooks module |
| `classes/` | Helper classes in the `Blueprint` namespace |

## Schema migrations

Fields, templates, roles and permissions are defined as small PHP files in `migrations/` and
created by RockMigrations with the MigrationHelper module. Don't create them by hand in the admin. Each environment gets the same schema
from the same files:

```bash
php site/modules/RockMigrations/migrate.php
```

Run this on staging and production after deploying code. Page content is not migrated; it stays
in each environment's database.

The file name is the name: `migrations/fields/message.php` creates the field `message`.
Fields are shared by the whole site and reused: name them for what they hold (`summary`,
`email`, `price`) and use the same field in every template that needs it, instead of one copy
per module. A template can give a shared field its own label or description. Use a specific
name only for something that belongs to one module alone (`invoice_number`). If two modules
define the same field or template, it is created once and only one definition is used.
Blueprint's template reuses the site's `summary` field.
Schema that belongs to the whole site goes in `site/RockMigrations/`.

To rename something, rename its file and add `'renamedFrom' => 'old_name'` to it. Deleting a
migration file does not delete the field or template. To remove something, delete it explicitly
in `migrations/afterData.php`.

## Starting a new module

1. Copy this folder and replace `Blueprint` with your module name everywhere.
2. Remove the example files and the example name constants in the module class.
3. Add your schema and endpoints, then go to Modules → Refresh and install the module.

## Example included

- **Templates:** `blueprint_items` (container) and `blueprint_item` (`title`, `summary`)
- **Permission:** `blueprint-manage`. The module ships no role: add the permission to your own
  roles (e.g. `site/RockMigrations/roles/editor.php`) and those roles get access to the items
- **Endpoint:** `GET /api/blueprint/items/`, which lists items; the "Items limit" setting caps the count
- **Hook:** `hooks/log-new-items.php` writes a line to the `blueprint` log when an item is added
