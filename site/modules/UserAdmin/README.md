# User Admin

Lets administrators manage users in Office instead of the ProcessWire admin, which only
developers (superusers) use.

## What it does

- Lists users with search, role and status filters.
- Adds users (email, name, phone, password, roles) and edits them.
- Deactivates users: they can't log in, are logged out everywhere, and their API keys stop
  working. Their records and history stay. Activate them again any time.
- Deletes users for good.

Who may do this: anyone with the `user-admin` permission. The `administrator` role has it.
Developers (superusers) are hidden from everyone else and can't be changed from Office.
Nobody can change their own roles, status or password there.

Making someone an administrator needs the `user-admin-all` permission in the installation
(ProcessWire's rule); without it, a developer does it in the ProcessWire admin.

## Install

Installed automatically by `site/RockMigrations/afterData.php` (with the Framework module).
No settings.

Agents and developers: see `AGENTS.md`. API reference: `/api/openapi/ui/` (tag UserAdmin).
