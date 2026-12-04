# MigrationHelper

Lets a module define its fields, templates, roles and permissions in a `migrations/` folder,
with the names you choose. RockMigrations puts the module name in front of everything a
module's `RockMigrations/` folder creates (`Shop/RockMigrations/fields/price.php` becomes
`shop_price`). With this module, `Shop/migrations/fields/price.php` creates `price`.

The files look exactly like RockMigrations config migration files, and everything runs in the
normal RockMigrations run:

```bash
php site/modules/RockMigrations/migrate.php
```

## Install

Modules → Refresh, then install **MigrationHelper** (it needs RockMigrations). Install it
before the modules that use it.

## Using it

```
site/modules/Shop/migrations/
├── fields/price.php
├── templates/product.php
├── permissions/shop-manage.php
├── roles/shop-editor.php
└── afterData.php
```

- The file name is the name. Fields are shared by the whole site: give them generic names
  (`summary`, `message`, `email`) and reuse them in every template; a template can give a
  field its own label or description. Use specific names only for things that belong to one
  module alone.
- Two modules may define the same field or template. It is created once; the module that
  created it keeps it, and the other definitions are skipped (shown in the migration log).
- To rename something, rename its file and add `'renamedFrom' => 'old_name'` to it. Data and
  access are kept.
- A module's `RockMigrations/` folder still works as before.

Details for developers and agents: `AGENTS.md`.
