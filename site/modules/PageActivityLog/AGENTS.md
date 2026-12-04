# PageActivityLog

Activity log for any page: notes written by users ("Called the client, will pay Friday") and
messages added by code ("Invoice 2026-00042 sent to ana@example.com"). Each entry is a hidden
child page of the page it belongs to, with template `activity_entry`. Who and when are
the entry's created user and date.

Entries are added **only on demand**, never on page saves: this is not an audit trail of
field changes. They are never edited. Only superusers delete single entries (permanently);
otherwise entries go only together with their page.

Structure and rules: `site/modules/Blueprint/AGENTS.md`. PHP API: [API.md](API.md).
Workflows: the `processwire-page-activity-log` skill. Office:
`office/src/features/page-activity-log/` (`<ActivityDrawer pageId />`, a button with a floating drawer).

## Schema

Files in `migrations/` (MigrationHelper; renamed from the prefixed `pageactivitylog_*` names
with `'renamedFrom'`). Constants in the module class: `PageActivityLog::field_message`,
`::template_entry`, `::permission_view`, `::permission_add`.

| Item | Name | Notes |
|---|---|---|
| Field | `message` | shared generic textarea (one language), reusable by other templates; max 5000 checked by the POST endpoint |
| Template | `activity_entry` | `message` (required here, field context), `noChildren`, `noMove`, no `parentTemplates` (goes under any page), `useRoles` with **no roles** |
| Permission | `activity-log-view` | read the log of pages the user can view |
| Permission | `activity-log-add` | add notes to pages the user can view |

The module creates no role. Give the permissions to the project's roles in their migration
files (`site/RockMigrations/roles/{role}.php`).

## Access

- Template access with no roles: only superusers see entries through JsonApi (`/api/pw/`),
  nobody edits them there, and they aren't in MCP. Entries are also `hidden`, so
  `$page->children()` skips them (but `numChildren` counts them).
- The endpoints require the permission **and** `$page->viewable(false)` on the parent page:
  the log follows the record's access, so knowing an ID isn't enough.
- The PHP API (`add()`, `find()`, `Page::addActivity()`, `Page::activities()`) checks
  nothing: callers decide.
- Entries can go under any page except an entry and the trash. ProcessWire checks a parent's
  `noChildren` / `childTemplates` only when a page is moved, so record templates need no
  changes.

## Endpoints

`api/` → `/api/page-activity-log/…`, documented at `/api/openapi/ui/`.

| Method | URL | Body / query | Response |
|---|---|---|---|
| GET | `/api/page-activity-log/{id}/` | `limit` 1–100 (default 25), `start` | `{items: [entry], total, start, limit}`, newest first |
| POST | `/api/page-activity-log/{id}/` | `{message}` (required, text, max 5000) | `201` entry |
| DELETE | `/api/page-activity-log/{id}/{entry}/` | | `{success, id}`. **Superusers only** (`$user->isSuperuser()`, not a permission), permanent (no trash) |

Entry: `{id, message, created (ISO 8601), createdUser: {id, name}}`. `401` guest, `403`
missing permission, `404` page missing, not viewable, an entry or in the trash, `422` invalid
input; DELETE: `403` for anyone but a superuser, `404` when the entry doesn't exist or belongs
to another page. No PUT/PATCH: entries can't be changed.

## Hooks

| Hook id | Hook | Does |
|---|---|---|
| `page-activity-log/page-add-activity` | `Page::addActivity(string $message): Page` (method) | adds an entry as the current user |
| `page-activity-log/page-activities` | `Page::activities(int $limit = 25, int $start = 0): PageArray` (method) | entries, newest first |
| `page-activity-log/delete-with-page` | before `Pages::delete` | a page whose only children are entries can be deleted without `recursive` (JsonApi `DELETE ?permanent=1`): its entries are deleted first |

Trashing a page moves its entries along; restoring brings them back.

## Rules

- Write entries from the feature that did something worth showing on the record: after
  sending an email (hook after `Mailer::send` or after `send()` returns), issuing an invoice,
  changing a status by an explicit action. Write a sentence for people, in the request
  language (`__()`), with the values that matter (number, recipient).
- Don't log every save, and don't put data meant for code in messages. A feature that needs
  structured history (old/new values) needs its own schema.
- Show more about the author (full name) by hooking after `PageActivityLog::entryToArray`.
