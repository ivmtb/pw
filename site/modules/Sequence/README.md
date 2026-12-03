# Sequence

Gives out document numbers such as `2026-00042` for invoices, offers, orders, reclamations or
any other kind of document. Each kind has its own counter, which can restart every year (or
month), and its own format with an optional prefix (`INV-2026-00042`, `P-26/0007`).

Two people saving an invoice at the same moment never get the same number. For invoices,
which legally need numbers without gaps, the number is taken together with saving the
invoice: if saving fails, the number is given back.

```php
$sequence = $modules->get('Sequence');

$sequence->next('offer');      // "2026-00007"
$sequence->peek('invoice');    // what the next invoice number will be, without using it
```

## Install

Modules → Refresh → install **Sequence**. It creates a small database table, `sequence`,
with the counters. Uninstalling keeps the table, so issued numbers are never lost by accident.

## Settings

Modules → Configure → Sequence:

- **Default pattern**, `{Y}-{n:5}` (year, dash, number with 5 digits).
- **Pattern per series**, one per line, e.g. `invoice = INV-{Y}-{n:5}`. A line here wins
  over the format a module sets in code.
- **Counters:** the last number taken in each series and the next one (read-only).

Tokens: `{n}` number, `{n:5}` number padded to 5 digits, `{Y}` 2026, `{y}` 26, `{m}` month.
With `{Y}` or `{y}` the counter restarts each year, with `{m}` each month.

Moving from another program mid-year: set the last number used there once, from the command
line (the `processwire-sequence` skill shows how). See `AGENTS.md` for conventions and
`API.md` for the PHP API.
