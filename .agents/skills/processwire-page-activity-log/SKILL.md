---
name: processwire-page-activity-log
description: Workflows for the PageActivityLog module (site/modules/PageActivityLog), the activity log of any record in this headless ProcessWire site - user notes and messages added by code, stored as hidden child pages, read and added through /api/page-activity-log/{id}/, shown in Office as an Activity button with a floating drawer (<ActivityDrawer pageId />). Use when a record (order, customer, invoice, offer, project) needs notes, a history or an activity timeline, when a feature should record that it did something on a record (email sent, invoice issued, status changed by an action, PDF generated), giving roles access to read or add notes, deleting an entry (superusers only), adding the activity drawer to an Office or PWA screen, showing the author's full name, or when entries are missing, not visible to a user (403/404), visible in /api/pw/, block deleting a page, or show up as children.
---

# Activity log (PageActivityLog module)

## Source of truth

- `site/modules/PageActivityLog/AGENTS.md`: schema, access, endpoints, hooks, rules.
- `site/modules/PageActivityLog/API.md`: PHP methods (`add()`, `find()`, `Page::addActivity()`…).
- `office/src/features/page-activity-log/`: the Office drawer (`activity-log.tsx`), delete dialog and `api.ts`.
- `processwire-migrations` (roles), `processwire-autoload-hooks` (writing entries from hooks),
  `processwire-multilanguage` (`__()` in messages), `office-app` (screens).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **On demand only.** An entry is written by a person (a note) or by code that just did
  something people should see on the record. Never on every save: it's not a change log.
- **Entries are never edited, and only superusers delete them**: `DELETE
  /api/page-activity-log/{id}/{entry}/` (permanent), the trash icon in Office. Don't add an
  edit endpoint or a delete permission for other roles; a wrong note is corrected with a new note.
- **Messages are sentences for people**, translated with `__()`, with the values that matter:
  `sprintf(__('Invoice %1$s sent to %2$s'), $number, $email)`. No JSON or IDs for code.
- **Access = permission + the record.** `pageactivitylog_view` / `pageactivitylog_add` and
  view access to the page. Don't give the entry template roles: that would expose every log
  through `/api/pw/`.
- **Office features don't import each other:** routes render `<ActivityDrawer pageId />` next to
  the feature's own components.

---

## 1. Give roles access

The module creates no role. Add the permissions to the project's role files:

```php
<?php namespace ProcessWire;
// site/RockMigrations/roles/sales.php
return [
	'page-view',
	'page-edit',
	'pageactivitylog_view',  // read the log of records the role can view
	'pageactivitylog_add',   // add notes to them
];
```

Migrate, then check `GET /api/auth/me/` lists both permissions for a user with the role.
Read-only roles (accounting, viewers) get only `pageactivitylog_view`.

## 2. Show the log on an Office screen

In the record's route (not inside another feature's component):

```tsx
import { HeaderActions } from "@/components/header-actions"
import { ActivityDrawer } from "@/features/page-activity-log/activity-log"

<HeaderActions>
  <ActivityDrawer pageId={page.id} />
</HeaderActions>
<PageHeader title={page.title} />
<PageForm page={page} title="Order" invalidates={[orderKeys.all]} />
```

Reference: `office/src/routes/_app/items/$id.tsx`. It renders an "Activity" button in the top bar
(right, opposite the breadcrumb; icon only on phones) that opens
a floating drawer (`SheetContent variant="floating"`): "Add a note" box and button, then the
entries, newest first. Keep it that minimal: no descriptions or helper text. Entries load
when the drawer opens and page with "Show older" (20 at a time). Without
`pageactivitylog_view` the button isn't rendered; without `pageactivitylog_add` there's no
note box; only superusers get the trash icon. After code adds an entry in a mutation the screen triggers,
invalidate `activityKeys.page(id)` from the route (or `activityKeys.all`).

The PWA copies the same feature folder (`pwa/src/features/page-activity-log/`) when it needs it.

## 3. Write an entry from code

Right after the action succeeded, in the feature module (endpoint, ability, hook, method):

```php
// after sending (or in a hook file after Mailer::send)
$order->addActivity(sprintf(__('Order confirmation sent to %s'), $email));

// in Sequence::issue()'s save callback, so it is rolled back with a failed save
$sequence->issue('invoice', function (string $number) use ($invoice, $pages) {
	$invoice->of(false);
	$invoice->invoices_number = $number;
	$pages->save($invoice);
	$invoice->addActivity(sprintf(__('Invoice %s issued'), $number));
});
```

- The author is the current user. In CLI scripts or cron that's guest unless you set a
  user first (`$users->setCurrentUser($users->get('system-user'))`).
- `addActivity()` throws on an empty message, an entry page, or the trash.
- Status changes: write the entry in the endpoint/ability that changes the status as an
  explicit action ("Marked as shipped"), not in a `Pages::saved` hook.

## 4. Show the author's full name

Entries return `createdUser: {id, name}`. To add a name from user fields, a hook file in the
site (or the module that owns those fields):

```php
<?php namespace ProcessWire;
// site/hooks/activity-author-name.php
return [
	'hook' => 'PageActivityLog::entryToArray',
	'handler' => function (HookEvent $event) {
		$user = $event->arguments(0)->createdUser;
		$name = trim("$user->first_name $user->last_name");
		$data = $event->return;
		$data['createdUser']['title'] = $name !== '' ? $name : $user->name;
		$event->return = $data;
	},
];
```

Then extend `activityEntrySchema` in Office (`title: z.string().optional()`) and show it.

## 5. Test

```bash
.agents/skills/processwire-page-activity-log/scripts/page-activity-log-smoke-test.sh https://pw.ddev.site
```

Creates a page, `zz-pal-*` users/roles and a `zz-pal-admin` superuser, checks the PHP API, the
endpoints (401, 403, 201, 422, 404, paging, superuser-only delete), that entries don't leak through `/api/pw/` or `children()`, and that
deleting the page deletes its entries. Cleans up afterwards. Then open the record in Office
as a user with the role: add a note (button and Ctrl+Enter), empty note error, "Show older",
no trash icon; then as a superuser: delete an entry (confirmation, entry gone).

## 6. Debug

| Symptom | Check |
|---|---|
| No Activity button in Office | User lacks `pageactivitylog_view` (`/api/auth/me/` → `access.permissions`) |
| No note box | User lacks `pageactivitylog_add` |
| `404 Page not found` | Page doesn't exist, user can't view it (template access), it's an entry, or it's in the trash |
| `403 Access denied` | Missing permission. Not template access on the entry template: that stays without roles |
| `422` | `message` empty, not a string, or over 5000 characters; `limit` over 100 |
| Entries visible in `/api/pw/` | Someone gave `pageactivitylog_entry` template access to a role: remove it (superusers always see them) |
| Entries in `children()` / a JsonApi children list | They're hidden; a selector with `include=hidden`/`status=all` as superuser shows them. Filter `template!=pageactivitylog_entry` |
| `numChildren` counts entries | Expected. Count real children with `$page->numChildren('template!=pageactivitylog_entry')` |
| Page can't be deleted: "has children" | It has children other than entries: delete recursively. Entries alone are removed by the `delete-with-page` hook |
| Delete returns `403` / no trash icon in Office | Only superusers can delete entries, by design |
| `Page::addActivity` undefined | Module not installed, or modules not refreshed after adding hook files |
| Author is "guest" | Entry written from CLI/cron without a current user (workflow 3) |
