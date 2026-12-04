# P3 Framework

Connects Core (this ProcessWire site) with P3's front ends: the Office dashboard and the
App (PWA).

- The ProcessWire admin's user menu gets **Office** and **App** links, opening in a new tab.
- Office reads its shell data (site name, logo, settings page, links to the admin and the
  App) from `GET /api/framework/office/`.
- Owns the schema every P3 project has (`migrations/`): the home page settings (project name,
  logo, accent color), the shared `summary` field, and the user profile fields **First name**,
  **Last name** and **Phone** (on the user template).
- Role **administrator** for the client's project owner: every feature in Office and the API,
  including features added later, but not the ProcessWire admin. Features can be withheld
  from administrators in the module settings (*Withhold from administrators*).
- Only superusers (developers) can use the ProcessWire admin; everyone else is sent to Office.

## Install

Installed automatically by the migrations (`site/RockMigrations/afterData.php`). By hand:
Modules → Refresh → install **P3 Framework**.

## Settings

Set the URLs per environment in `.env`:

```
OFFICE_URL=https://office.example.com
APP_URL=https://app.example.com
CMS_URL=https://cms.example.com
```

Or in Modules → Configure → P3 Framework (a value there wins over `.env`). A link without a
URL is hidden; leave `APP_URL` / `CMS_URL` empty until the PWA / CMS app is deployed.
