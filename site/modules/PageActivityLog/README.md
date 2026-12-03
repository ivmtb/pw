# PageActivityLog

An activity log for any record: an order, a customer, an invoice. People add notes
("Called the client, will pay Friday") and features add messages when they do something
("Invoice 2026-00042 sent to ana@example.com"). Each entry shows who wrote it and when.

Entries are only added on purpose, never automatically on every save, and can't be edited. Only
superusers can delete an entry, for example a note written on the wrong record.
They are stored as hidden child pages of the record, so they move to the trash and are
deleted together with it.

Office and the PWA read and add entries through `/api/page-activity-log/{id}/`.

## Install

Modules → Refresh, then install **PageActivityLog**. It creates the entry template, its
message field and two permissions.

## Access

Give roles these permissions in their migration files:

- **pageactivitylog_view**: read the log of records the user can see.
- **pageactivitylog_add**: add notes to records the user can see.

A user only ever sees the log of records they can see themselves.

## Settings

None.
