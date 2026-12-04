# Framework

Glue between Core and P3's front ends (Office, PWA, CMS). Its only schema is who may use
Office: permission `office-use`, role `office-user` (`migrations/`). Installed by
`site/RockMigrations/afterData.php` so every environment has it.

## What it owns

| Part | What |
|---|---|
| Settings | `officeUrl`, `appUrl`, `cmsUrl` (Modules → Configure → Framework). Empty = `OFFICE_URL` / `APP_URL` / `CMS_URL` from `.env` (preferred: they differ per environment and survive database copies) |
| `api/office.get.php` | `GET /api/framework/office/`: Office and CMS shell data (site name, logo, `theme.accent` (home page `accent_color`), settings page, `links.admin`, `links.profile`, `links.app`, `links.office`, `links.cms`; the CMS app reads it too). Values are null when the user may not use them |
| `hooks/user-apps-tab.php` | **Apps and AI** tab in the user editor (admins): which apps the user can open, AI role, warnings for common role mistakes, guides for Office user, CMS user, AI agent user. Read-only; roles stay in the Roles field |
| `hooks/admin-app-links.php` | Adds **Office**, **App** and **CMS** to the ProcessWire admin user menu (new tab), each only when its URL is set |

## Using the apps

A user may open Office only with `office-use` (role `office-user`), and the CMS only with
`cms-use` (role `cms-user`, Cms module), whatever their other roles. Superusers always may.
`GET /api/framework/office/` returns `access: { office, cms }` and hides the links to apps the
user can't use; each app sends such users to its `/no-access` screen; the CMS's start
endpoint (`/api/cms/me/websites/`) answers 403. To cut someone off an app, remove that role.
People get `office-user`/`cms-user`; AI agent users never do (they have `*-ai-agent` roles).
Data access is unchanged: roles and template access decide what anyone can read or change.

## PHP API

```php
/** @var Framework $framework */
$framework = $modules->get('Framework');
$framework->officeUrl();  // "https://office.example.com/" or null
$framework->appUrl();     // "https://app.example.com/" or null
$framework->cmsUrl();     // "https://cms.example.com/" or null (CMS app, Cms module)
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
