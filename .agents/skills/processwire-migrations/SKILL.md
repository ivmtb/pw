---
name: processwire-migrations
description: Workflows for managing the ProcessWire schema (fields, templates, roles, permissions, template access) with RockMigrations config migrations, one PHP file per item in site/RockMigrations/ or a module's migrations/ folder (MigrationHelper, names without module prefix) or RockMigrations/ folder. Use when adding, changing, renaming or deleting a field, template, role or permission, setting template access, moving schema that was created in the admin into files, adding schema to a module, deploying schema to staging/production, or when a migration fails or doesn't apply.
---

# ProcessWire schema migrations (RockMigrations)

## Source of truth

- `site/modules/Blueprint/AGENTS.md`: module structure and the migration rules (names,
  constants, hook files). `site/modules/Blueprint/migrations/` has one working example per type.
- `site/modules/MigrationHelper/AGENTS.md`: module `migrations/` folders (names without prefix,
  shared definitions and ownership, `renamedFrom`, run order).
- `site/modules/Framework/migrations/`: P3's own schema (home page settings, `summary`, user
  profile fields `first_name`, `last_name`, `phone`). `site/RockMigrations/` is for the
  project's own schema and its languages (`beforeAssets.php`).
- RockMigrations docs: `site/modules/RockMigrations/docs/` (`config-migrations/`,
  `config-migrations-hooks/`, `repeaters/`, …). The method reference is the source of
  `site/modules/RockMigrations/RockMigrations.module.php` (`createField`, `setFieldData`,
  `setTemplateData`, `setTemplateAccess`, `deleteField`, `renameField`, `createPage`, …).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **All schema is in files.** Fields, templates, roles, permissions and template access are only
  created or changed by migration files. Never change them in the admin, with one-off scripts or
  with the JsonApi/ApiRouter. The admin is only for trying settings out (workflow 4).
- **Schema only, not content.** Pages stay in each environment's database. Pages that the schema
  needs, such as a parent for a page reference field, are created in a hook file (workflow 5).
- **One file per item**, named after the item:

| Location | Item name | Use for |
|---|---|---|
| `site/RockMigrations/{type}/{name}.php` | `{name}` | Site-wide schema |
| `site/modules/{Module}/migrations/{type}/{name}.php` | `{name}` | Schema of a module (MigrationHelper): use this |
| `site/modules/{Module}/RockMigrations/{type}/{name}.php` | `{module}_{name}` (lowercased) | Older modules and third-party modules |

  Names are global. Two modules may define the same field or template: it is created once and
  one file owns it (a `site/RockMigrations/` or `RockMigrations/` file, else the module that
  created it, else the first module alphabetically); the other definitions are skipped and
  logged.

  `{type}` is `fields`, `templates`, `roles` or `permissions`.
- **Changes are additive.** Deleting a file, removing a key or removing a permission from a role
  file changes nothing in the database. Removals are explicit (workflow 6).
- **Every environment runs the same files:** `php site/modules/RockMigrations/migrate.php`.

| File | Returns |
|---|---|
| `fields/{name}.php` | array of field settings for `$rm->setFieldData()`, `'type'` required |
| `templates/{name}.php` | array of template settings for `$rm->setTemplateData()` (`[]` is allowed) |
| `roles/{name}.php` | array of permission names (`[]` is allowed) |
| `permissions/{name}.php` | the permission title as a string, or `['title' => …]` (module `migrations/` only, e.g. with `'renamedFrom'`) |
| `beforeAssets.php`, `afterAssets.php`, `beforeData.php`, `afterData.php` | nothing; hook code that runs at that stage |

Every file starts with `<?php`, `namespace ProcessWire;` and a docblock naming the item.
Indent with tabs.

### How a run works

1. `beforeAssets.php` hooks.
2. **First pass:** every field, template, role and permission is created if it is missing
   (fields with their `type`, nothing else yet).
3. `afterAssets.php` hooks. Everything exists now, without settings.
4. `beforeData.php` hooks.
5. **Second pass:** every file's settings are applied.
6. `afterData.php` hooks.

Module `migrations/` folders run inside step 3 (their `beforeAssets`, renames, create,
`afterAssets`) and step 4 (their `beforeData`, settings, `afterData`), so their items exist
before any settings are applied and are complete before step 5.

Because of the two passes, files may reference each other in any order. For example, templates can
list each other in `childTemplates` and `parentTemplates`, and a field can be used by a template
defined in a later file.

Runs happen:
- on `php site/modules/RockMigrations/migrate.php`, which refreshes modules and runs every file;
- on Modules → Refresh;
- right before a module is installed, for that module's files (`RockMigrations/` and `migrations/`);
- on the next web request after a migration file changes, for the changed files only, in any
  environment.

Module files are only watched while the module is installed.

---

## 1. Add or change a field

1. **Pick the location:** project-wide → `site/RockMigrations/fields/`. Part of a module →
   `site/modules/{Module}/migrations/fields/`.
2. **Name the file** after the field, in lowercase with underscores (`hero_image.php`). Field names
   allow `[a-z0-9_]` only. Never set `'name'` in the array: the file name is the name, and a
   `'name'` key breaks the second pass.
3. **Write the settings.** Only list what differs from the field type's defaults:

```php
<?php

namespace ProcessWire;

/**
 * Field: hero_image
 */
return [
	'type' => 'image',
	'label' => 'Hero image',
	'description' => 'Wide image shown at the top of the page.',
	'maxFiles' => 1,
	'outputFormat' => 2, // single image
	'extensions' => 'jpg jpeg png webp',
];
```

   `type` is the Fieldtype module name without `Fieldtype`, case-sensitive after the first
   letter (`text`, `textarea`, `integer`, `checkbox`, `email`, `URL`, `datetime`, `page`,
   `image`, `file`, `options`, `repeater`, `pageTitle`, …), or the full class name. A Fieldtype
   module that isn't installed yet is installed automatically. Add `*Language`
   (`'text*Language'`) to get the multi-language type. LanguageSupport and the site's languages
   are installed by `site/RockMigrations/beforeAssets.php` (`$rm->addLanguage('es', 'Español')`);
   add a language there (`processwire-multilanguage` skill: translated labels, language IDs). If you don't know a setting's key or value, configure
   the field in the admin first and export it (workflow 4).
4. **Add it to templates** (workflow 2). A field that no template uses is never shown.
5. **Run and verify** (workflow 8).

To change a field, edit its file and run again. Settings you remove from the file keep their
current value in the database. Set them back to the default explicitly instead.

Changing `type` on a field that already has data converts or loses that data. Ask the user first.

## 2. Add or change a template

```php
<?php

namespace ProcessWire;

/**
 * Template: article
 */
return [
	'label' => 'Article',
	'fields' => [
		'title',
		'summary',
		'hero_image' => ['columnWidth' => 50], // per-template field settings (context)
		'body',
	],
	'parentTemplates' => ['articles'],
	'noChildren' => 1,
];
```

- **`fields`** adds the listed fields in this order and keeps fields that aren't listed.
  **`fields-`** also removes fields that aren't listed, which deletes those fields' data on
  pages using this template. Only use `fields-` when the user wants an exact field list.
- **Reference by name:** fields, `childTemplates` and `parentTemplates` use names. Items of a
  module's `RockMigrations/` folder need their prefixed name (`shop_price`).
- **Headless:** there are no template files. Don't create any.
- **Access** is not set here; it goes in `afterData.php` (workflow 3).

## 3. Roles, permissions and template access

```php
// site/RockMigrations/permissions/article-publish.php
return 'Publish articles';

// site/RockMigrations/roles/editor.php
return ['page-view', 'page-edit', 'article-publish'];
```

```php
// site/RockMigrations/afterData.php
<?php

namespace ProcessWire;

$rm = rockmigrations();
$rm->setTemplateAccess('article', 'guest', 'view');
$rm->setTemplateAccess('article', 'editor', 'view, edit, create');
$rm->setTemplateAccess('articles', 'editor', 'view, edit, add');
```

- `setTemplateAccess()` turns on `useRoles` and only adds access. Pass `true` as the 4th
  argument to reset that role's access on that template to exactly the list.
- Roles control what the API returns (see `processwire-auth`), so check access with a guest
  and with the role after changing it (workflow 8).
- `superuser` and `guest` exist already. Don't create files for them.
- Name permissions and roles with hyphens, like ProcessWire's own (`page-edit`), in
  `site/RockMigrations/` and in a module's `migrations/` (`blueprint-manage`). Roles belong to
  the project (`site/RockMigrations/roles/`); modules ship permissions only. A permission file
  in `migrations/` may return `['title' => …, 'renamedFrom' => 'old-name']`.

## 4. Move existing schema into files

For items created in the admin or by the site profile, or for settings you configured in the
admin to find their keys, export them:

```bash
S=.agents/skills/processwire-migrations/scripts/export.php
ddev exec php $S field body                     # print to stdout
ddev exec php $S template basic-page --write    # → site/RockMigrations/templates/basic-page.php
ddev exec php $S role shop-editor --write=site/modules/Shop/migrations      # module: roles/shop-editor.php
ddev exec php $S permission page-publish
```

- The script is read-only. It exports only settings that differ from the defaults, and it never
  overwrites an existing file.
- A template's access is printed as `setTemplateAccess()` lines to copy into `afterData.php`.
- Review the output: remove settings that shouldn't be managed, and check that every field the
  template lists has a file or is a core field (`title`).
- Then run the migration. The result must be a no-op: nothing in the database changes.

To try settings out: change the item in the admin on dev, export it, copy the keys you need
into the file, then run the migration so the file is the source again.

## 5. Pages the schema needs

A page reference field that needs a parent page, a container page for a section, and similar:
create the page in `afterAssets.php`. At that point the templates exist, and the field's
settings are applied afterwards.

```php
<?php

namespace ProcessWire;

$rm = rockmigrations();
$rm->createPage(template: 'articles', parent: 1, name: 'articles', title: 'Articles');
```

`createPage()` doesn't create the page again if it exists. Keep all hook code idempotent: it
runs on every migration.

## 6. Rename or delete

**In a module's `migrations/` folder, rename with the file:** rename the file and add
`'renamedFrom' => 'old_name'` (or a list) to it. The next run renames the existing field,
template (and its fieldgroup), permission or role before creating anything, so it keeps its
data, ids, access and role assignments. Nothing happens when the new name exists already.
Keep the key until every environment has run it.

Elsewhere, do it in `afterData.php` (or `beforeAssets.php` for a rename, so the new file finds
the renamed item). Remove the line once every environment has run it.

```php
$rm->renameField('teaser', 'summary');          // keep the data; then rename the file
$rm->deleteField('old_field', true);            // deletes the field and its data everywhere
$rm->deleteTemplate('old-template', true);      // the template must have no pages
$rm->removePermissionFromRole('page-delete', 'editor');
$rm->removeTemplateAccess('article', 'editor');
$rm->deleteRole('old-role');
$rm->deletePermission('old-permission');
```

Delete the item's migration file in the same change. Deleting a field or template deletes
content on every environment: confirm with the user first.

## 7. Schema of a module

Follow `site/modules/Blueprint/`:

- Put the files in `site/modules/{Module}/migrations/{type}/` (MigrationHelper module). The
  file name is the full name: no prefix is added. Hook files go in the folder's root, as in
  `RockMigrations/`.
- **Fields are generic and reused:** name a field for what it holds (`summary`, `message`,
  `email`) and use it in every template that needs it; don't create prefixed copies per module.
  Per-template label, description, notes, required, rows or columnWidth go in the template's
  field context: `'fields' => ['summary' => ['description' => '…']]`. Check whether the field
  exists (`site/RockMigrations/fields/`, `Framework/migrations/fields/`, other modules'
  `migrations/fields/`) before adding one.
- Specific names only for a field or template that belongs to this module alone
  (`activity_entry`, `invoice_number`): templates often, fields rarely. Permissions and roles
  are specific (`blueprint-manage`).
- Sharing is fine: when several modules need the same field (`email`, `phone`), each may
  define it so it works alone. Keep the definitions identical; one file owns the item and the
  log warns when a skipped field's `type` differs.
- Define the names PHP code uses as class constants in the module class
  (`const field_x = 'invoice_number';`) and use `MyModule::field_x` in code, full names in
  migration files.
- Add `'RockMigrations'` and `'MigrationHelper'` to the module's `requires`.
- Installing the module runs its migrations first. Uninstalling it removes nothing; its
  definitions stop being used, and another module's definition of a shared item takes over.
- A module's `RockMigrations/` folder still works (prefixed names, constants generated in
  `RockMigrationsConstants.php`); third-party modules use it.

The site has the same constants for site schema in `site/RockMigrationsConstants.php`
(`RockMigrationsConstants::template_basic_page`). RockMigrations loads both automatically.

## 8. Run, verify, deploy

Run on dev:

```bash
ddev exec php site/modules/RockMigrations/migrate.php 2>&1 | grep -v '^\s*$' | tail -40
```

The log lists each file in both passes and each hook. In debug mode, an error in a file throws
and stops the run; read it in the output or in Setup → Logs → rockmigrations.

Verify the result:

```bash
ddev exec 'php -r '\''include "index.php"; $t=$templates->get("article"); echo implode(",", $t->fieldgroup->explode("name")), " | roles=", implode(",", $t->roles->explode("name")), "\n";'\'''
```

Also check what the API now returns: `GET /api/pw/` lists templates and fields (JsonApi), and the
OpenAPI spec has a schema per template (`processwire-openapi`).

Deploy to staging and production: deploy the code (all `RockMigrations/` and `migrations/`
folders, `RockMigrationsConstants.php` files, modules), then run
`php site/modules/RockMigrations/migrate.php` on the server. Don't rely on the automatic run on
the first web request: the deploy step makes the run happen at a known time, and errors show
in the deploy log. Take a database backup before runs that rename or delete.

Before running a risky change on dev, take a snapshot: `ddev snapshot --name before-<change>`.

## 9. Debug

| Symptom | Check |
|---|---|
| `Fieldtype … not found` / wrong type | `type` is case-sensitive after the first letter: `URL`, not `url`; `pageTitle`, not `pagetitle` |
| `No config for …` / `Not an array` | The file must `return` an array (a string for permissions). A field needs `'type'` |
| Field created with the wrong name, settings not applied | `'name'` key in a field file: remove it and rename the file |
| Module item has an unexpected name | In `RockMigrations/`, items are `{module}_{file}` (`Shop/RockMigrations/fields/price.php` → `shop_price`); in `migrations/` the file name is the name |
| Template doesn't get a field | Name typo, or a `RockMigrations/` item without its prefix (`price` vs `shop_price`). Check the log for `Field … not found` |
| Change in a module's file isn't applied | Module not installed: its files aren't watched. Install it, or run `migrate.php` after installing |
| `Skip fields x (…): defined by …` in the log | Another file owns that name (MigrationHelper). Change the owner's file, or rename yours if it is a different thing |
| `migrations/` folder ignored | MigrationHelper not installed, or `MigrationHelper: create assets` missing from the log |
| Removed a setting, field still has it | Additive: set the default value explicitly, or use workflow 6 |
| Removed a permission from a role file, role still has it | Use `removePermissionFromRole()` (workflow 6) |
| `childTemplates` / page reference parent missing | Templates must exist first (two passes handle it). Pages go in `afterAssets.php` |
| Data lost after changing `type` | Restore the snapshot. Type changes convert data: plan them with the user |
| Constant missing (`MyModule::field_x`) | `RockMigrationsConstants.php` must exist in the module root (or `site/`); run `migrate.php` to regenerate it |
