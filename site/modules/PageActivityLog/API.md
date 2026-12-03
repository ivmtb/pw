# PageActivityLog

Activity log entries of a page: hidden child pages with template `pageactivitylog_entry`.
The module is not autoloaded; get it when you need it, or use the `Page` methods its hooks add:

```php
$log = $modules->get('PageActivityLog');

$order->addActivity("Invoice $number sent to $email"); // same as $log->add($order, …)
$entries = $order->activities(10);                    // same as $log->find($order, 10)
```

Conventions: `AGENTS.md`. None of these methods check access.

---

## Page methods

Added by the module's hook files (AutoloadHooks), available while the module is installed.

| Method | Returns | Description |
|---|---|---|
| `$page->addActivity(string $message)` | `Page` | Adds an entry as the current user. Same as `add()` |
| `$page->activities(int $limit = 25, int $start = 0)` | `PageArray` | Entries, newest first. Same as `find()` |

## Module methods

| Method | Returns | Description |
|---|---|---|
| `add(Page $page, string $message)` | `Page` | Adds an entry (trimmed message) as the current user and returns it, reloaded. Throws `WireException` when the message is empty or the page can't have a log |
| `find(Page $page, int $limit = 25, int $start = 0)` | `PageArray` | Entries newest first; `getTotal()` for pagination. `$limit` is clamped to 1–100 |
| `canHaveLog(Page $page)` | `bool` | False for a NullPage, an entry, the trash and pages in it |
| `getEntry(Page $page, int $entryId)` | `Page` | One entry of the page, or a NullPage (missing, or belongs to another page) |
| `deleteEntry(Page $entry)` | `void` | Deletes the entry permanently. Throws `WireException` when it isn't an entry. No access check: the API allows it to superusers only |
| `deleteAll(Page $page)` | `int` | Deletes the page's entries, returns how many |
| `entryToArray(Page $entry)` | `array` | `{id, message, created, createdUser: {id, name}}`, the API format. Hookable |

## Constants

| Constant | Value |
|---|---|
| `PageActivityLog::field_message` | `pageactivitylog_message` (read the text: `$entry->pageactivitylog_message`) |
| `PageActivityLog::template_entry` | `pageactivitylog_entry` |
| `PageActivityLog::permission_view` | `pageactivitylog_view` |
| `PageActivityLog::permission_add` | `pageactivitylog_add` |
| `PageActivityLog::defaultLimit`, `::maxLimit` | `25`, `100` |

## Example: record a sent invoice

```php
$modules->get('Mailer')->template('invoice', $data)->to($email)->send();
$invoice->addActivity(sprintf(__('Invoice %1$s sent to %2$s'), $invoice->title, $email));
```
