# Framework

Glue between Core and P3's front ends (Office, PWA, CMS), and owner of the schema every P3
project has (`migrations/`). Installed by `site/RockMigrations/afterData.php` so every
environment has it; `site/RockMigrations/` keeps only the project's own schema and languages.

## What it owns

| Part | What |
|---|---|
| Settings | `officeUrl`, `appUrl`, `cmsUrl` (Modules → Configure → Framework). Empty = `OFFICE_URL` / `APP_URL` / `CMS_URL` from `.env` (preferred: they differ per environment and survive database copies). `withholdModules`, `withholdPermissions`: what administrators don't get (below) |
| `api/office.get.php` | `GET /api/framework/office/`: Office and CMS shell data (site name, logo, `theme.accent` (home page `accent_color`), settings page, `links.admin`, `links.profile` (superusers only), `links.app`, `links.office`, `links.cms`; the CMS app reads it too). Values are null when the user may not use them |
| `hooks/user-apps-tab.php` | **Apps and AI** tab in the user editor (admins): which apps the user can open, AI role, warnings for common role mistakes, guides for Office user, administrator, CMS user, AI agent user. Read-only; roles stay in the Roles field |
| `migrations/` | P3's own schema, see below |
| `hooks/admin-app-links.php` | Adds **Office**, **App** and **CMS** to the ProcessWire admin user menu (new tab), each only when its URL is set |
| `hooks/admin-superusers-only.php` | Only superusers use the ProcessWire admin; anyone else logged in is sent to Office (403 without `OFFICE_URL`). Login/logout still work |
| `hooks/sync-administrator.php` | Keeps the `administrator` role complete (below) |

## Schema (`migrations/`)

| Item | What |
|---|---|
| template `home` | Global project settings: `title` (project name), `logo`, `accent_color` (`fields-`: exact list) |
| fields `logo`, `accent_color` | Home page settings, served by `GET /api/framework/office/` |
| field `summary` | Shared short plain-text introduction (Blueprint items, Cms websites); templates set their own label/description in context |
| fields `first_name`, `last_name`, `phone` | User profile. Generic: reuse them on any record about a person (contacts, customers). `phone` is text (keeps `+`, leading zeros), pattern `^\+?[0-9 ()./-]{3,30}$` |
| permission `office-use`, role `office-user` | Who may use Office (below) |
| role `administrator` | Project owner: everything except the ProcessWire admin (below) |
| `afterData.php` | Adds `first_name`, `last_name` (before `email`, 50% wide) and `phone` (after `email`) to every user template and to the admin profile (ProcessProfile `profileFields`); runs `syncAdministrator()`; imports `site/languages/{name}.csv` into each language |

User fields reach the apps in `GET /api/auth/me/` → `user.fields` (Auth); Office and the CMS
show `first_name last_name` as the display name, else the user name (`src/lib/auth.ts`).
Superusers edit them in the admin; Office shows them on the Profile screen (read-only).

To add another profile field: a file in `migrations/fields/`, add it to the user templates
and `$profileFields` in `migrations/afterData.php`.

## Using the apps

A user may open Office only with `office-use` (role `office-user`), and the CMS only with
`cms-use` (role `cms-user`, Cms module), whatever their other roles. Superusers always may.
`GET /api/framework/office/` returns `access: { office, cms }` and hides the links to apps the
user can't use; each app sends such users to its `/no-access` screen; the CMS's start
endpoint (`/api/cms/me/websites/`) answers 403. To cut someone off an app, remove that role.
People get `office-user`/`cms-user`; AI agent users never do (they have `*-ai-agent` roles).
Data access is unchanged: roles and template access decide what anyone can read or change.

**The ProcessWire admin is for developers.** Only superusers may use it
(`hooks/admin-superusers-only.php`); clients, the project owner included, work in Office, the
CMS and the App. `links.admin` / `links.profile` are null for everyone else.

## Administrator (project owner)

Role `administrator`: the client's owner of the app. It gets everything a superuser gets in
the apps and the API, without the ProcessWire admin, and without editing anything per
feature: `Framework::syncAdministrator()` gives the role

- every permission, except `administratorNever` (`mcp-use`, `cms-mcp-use`, `cms-use`,
  `page-edit-created`: AI access and the CMS stay their own roles) and withheld ones;
- view, edit, create and add on every non-system template with access control (`useRoles`),
  except templates with `'noAdministrator' => 1` in their migration file (superusers only,
  e.g. PageActivityLog's `activity_entry`) and withheld ones; templates that inherit access
  get it from their parents;
- view and edit on every field with access control.

It saves only what changes, and runs on every migration (`migrations/afterData.php`), after a
module is installed, after the settings are saved, and after a permission, template or field
is saved (`hooks/sync-administrator.php`, only that item). So a new module's permissions and
templates reach administrators with no change to any file.

**Withhold** features from every administrator of an installation (e.g. a smaller plan):
Modules → Configure → P3 Framework → *Withhold from administrators*: modules (their
`migrations/` permissions, templates and fields, via MigrationHelper) and single permissions.
Saving applies it at once, both ways. A template that must stay superuser-only in every
project gets `'noAdministrator' => 1` in its migration file instead.

Administrators can open Office (they get `office-use`) and manage users there (`user-admin`,
UserAdmin module, Office → Users); add `office-ai-user` for their own AI
apps, `cms-user` + a website role for the CMS. Never give `administrator` to AI agent users.
Office code treats them like anyone else: check permissions and template access (`can()`,
`hasPermission()`), never the role name.

## PHP API

```php
/** @var Framework $framework */
$framework = $modules->get('Framework');
$framework->officeUrl();  // "https://office.example.com/" or null
$framework->appUrl();     // "https://app.example.com/" or null
$framework->cmsUrl();     // "https://cms.example.com/" or null (CMS app, Cms module)
$framework->syncAdministrator();          // sync the administrator role (all, or one Permission|Template|Field)
$framework->administratorWithheld();      // ['permissions' => […], 'templates' => […], 'fields' => […]]
```

URLs always end with `/`.

## Rules

- Framework-level only: things every project built on P3 needs to connect Core with Office
  and the PWA. Project features go in their own modules; project endpoints in `site/api/`.
- Front ends never hard-code each other's or the admin's URLs: Core returns them here.
- Adding a link Office should show: add it to `links` in `api/office.get.php` (null when the
  user may not use it), to `_openapi.php`, and to `office/src/lib/office.ts`.
- The front-end URLs are not CORS settings: Office and PWA origins still go in Auth's
  `corsOrigins` (see `site/modules/Auth/AGENTS.md`).
