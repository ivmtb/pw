---
name: processwire-sequence
description: Workflows for the Sequence module (site/modules/Sequence), document numbers per series and year (2026-00042) for this headless ProcessWire site - atomic, gapless when taken with the save, optional prefixes. Use when a feature needs numbers for invoices, offers, orders, reclamations, credit notes, delivery notes, receipts or any other document type, when numbering per year, month, location or cash register, choosing a number format or prefix, issuing a draft document, continuing numbering from an old system, when two documents got the same number, an invoice number is missing (a gap), the year of a number is wrong, or a deadlock/lock wait comes from the sequence table.
---

# Document numbers (Sequence module)

## Source of truth

- `site/modules/Sequence/AGENTS.md`: conventions and rules.
- `site/modules/Sequence/API.md`: every method, options, pattern tokens, settings.
- `processwire-migrations` skill: the text field that stores the number.
- `processwire-api-router` / `processwire-abilities` skills: the endpoint or ability that issues a document.

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **One series per numbered document type**, named after it: `invoice`, `offer`, `order`,
  `reclamation`, `credit-note`. Series are created on first use; there is no list to register.
- **Invoices (and anything legally gapless) use `issue()`**, which saves the document in the
  same transaction as the number. `next()` is for series where a gap doesn't matter.
- **Numbers are given at issue time.** Drafts have no number; issued documents are never
  deleted (cancel them with a credit note).
- **Pass the document's date**, not today, so the number lands in the right year.
- **Never compute numbers yourself** (`max()` + 1, counters in module config or a page field).

---

## 1. Give a document type its number

Field for the formatted number, in the feature module's migrations:

```php
<?php namespace ProcessWire;
// site/modules/Invoices/RockMigrations/fields/number.php
return [
	'type' => 'text',
	'label' => 'Number',
	'maxlength' => 32,
	'collapsed' => Inputfield::collapsedNoLocked,  // shown, not editable in the admin
];
```

The feature sets its default pattern in code; the site can override it per series in
Modules → Configure → Sequence.

## 2. Issue an invoice (gapless)

An ApiRouter endpoint or ability that turns a draft into an issued invoice:

```php
<?php namespace ProcessWire;
// site/modules/Invoices/api/{id}/issue.php
/** Issue a draft invoice: gives it its number. POST */

$invoice = $pages->get((int) $id);
if (!$invoice->id || $invoice->template->name !== 'invoices_invoice') throw new Wire404Exception();
if ($invoice->invoices_number !== '') return ['error' => 'Already issued', 'status' => 409];

$totals = $modules->get('Money')->totals($items);   // compute totals before, outside the lock

$number = $modules->get('Sequence')->issue('invoice', function (string $number) use ($invoice, $totals) {
	$invoice->of(false);
	$invoice->invoices_number = $number;
	$invoice->invoices_status = 'issued';
	$invoice->invoices_total = $totals['total'];
	$invoice->save();
}, ['date' => $invoice->invoices_date ?: time(), 'pattern' => '{Y}-{n:5}']);

return ['number' => $number];
```

Keep the callback short: the series is locked until it returns, so every other invoice being
issued waits. Generate the PDF and send the email **after** `issue()` returns (`processwire-pdf`,
`processwire-mailer`), never inside the callback.

## 3. Offers, orders, reclamations (gaps allowed)

```php
$offer->offers_number = $modules->get('Sequence')->next('offer', ['date' => $offer->offers_date, 'pattern' => 'P-{Y}-{n:4}']);
$offer->save();
```

Or use `issue()` anyway when "no gaps" is wanted; the cost is the same.

## 4. Several series of one type

Separate numbering per location, cash register or company: one series each, picked from
the document.

```php
$series = 'invoice.' . $invoice->invoices_location->name;   // invoice.belgrade, invoice.novi-sad
$sequence->issue($series, $save, ['date' => $invoice->invoices_date, 'pattern' => 'BG-{Y}-{n:5}']);
```

Patterns per series go in the settings (`invoice.novi-sad = NS-{Y}-{n:5}`). Credit notes
are their own series (`credit-note`), not negative invoice numbers.

## 5. Show the next number (preview)

```php
return ['next' => $modules->get('Sequence')->peek('invoice', ['date' => $date, 'pattern' => '{Y}-{n:5}'])];
```

Label it "next number (estimated)" in Office/PWA. Never save a peeked number.

## 6. Continue from an old system

The client issued 2026-00041 in their previous program. Once, on the server:

```bash
echo "\$modules->get('Sequence')->setCurrent('invoice', 41, ['date' => '2026-01-01']);" | php index.php --at-stdin
# DDEV: ... | ddev exec php index.php --at-stdin
```

Next invoice: 2026-00042. Lowering a counter needs `['force' => true]` and repeats numbers
that already exist: only after deleting test documents, never in production. Every
`setCurrent()` is logged in the `sequence` log.

---

## Testing

```bash
.agents/skills/processwire-sequence/scripts/sequence-smoke-test.sh          # 6 processes × 25
.agents/skills/processwire-sequence/scripts/sequence-smoke-test.sh 20 30    # heavier
```

About 30 checks (patterns, periods, rollback on a failed save, joining a caller's
transaction, `setCurrent()`), then parallel PHP processes take numbers from one series and
the script checks they are unique and 1..N without gaps. It uses throwaway series and
deletes them. Run it after changing the module.

## Debugging

| Symptom | Cause / fix |
|---|---|
| Two documents with the same number | Number computed outside Sequence, or a `setCurrent(…, force)` lowered the counter; search the `sequence` log |
| Gap in invoice numbers | `next()` used where `issue()` belongs, a document deleted after issue, or numbered at create time instead of issue time |
| Number in the wrong year | No `date` passed (defaults to now), or the pattern has no `{Y}`/`{y}` |
| Counter restarted at 1 | The pattern's period tokens changed (`{Y}` added/removed), which starts a new counter; or the table was dropped |
| Issuing is slow, lock wait timeouts | Slow work (PDF, email, HTTP) inside the `issue()` callback; move it after |
| `Sequence: … InnoDB is required` | The table or database is MyISAM; `$config->dbEngine = 'InnoDB'` and convert the table |
| `pattern '…' needs {n}` | Pattern line in the settings or option without `{n}`; the counters table in the settings shows bad lines |
