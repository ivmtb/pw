# Framework

Glue between Core and P3's front ends (Office, PWA). No schema of its own; installed by
`site/RockMigrations/afterData.php` so every environment has it.

## What it owns

| Part | What |
|---|---|
| Settings | `officeUrl`, `appUrl` (Modules → Configure → Framework). Empty = `OFFICE_URL` / `APP_URL` from `.env` (preferred: they differ per environment and survive database copies) |
| `api/office.get.php` | `GET /api/framework/office/`: Office shell data (site name, logo, settings page, `links.admin`, `links.profile`, `links.app`). Values are null when the user may not use them |
| `hooks/admin-app-links.php` | Adds **Office** and **App** to the ProcessWire admin user menu (new tab), each only when its URL is set |

## PHP API

```php
/** @var Framework $framework */
$framework = $modules->get('Framework');
$framework->officeUrl();  // "https://office.example.com/" or null
$framework->appUrl();     // "https://app.example.com/" or null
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
