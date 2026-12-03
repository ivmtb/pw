# Sequence

Utility module: document numbers (`2026-00042`) for invoices, offers, orders, reclamations
and any other series, one counter per series name and period, taken atomically. It has one
table of its own (`sequence`, created on install) and no fields, templates, endpoints,
abilities or hooks, and does not follow the Blueprint structure.

Full PHP API: [API.md](API.md). Workflows (numbering a new document type, gapless invoices,
continuing from an old system, testing): the `processwire-sequence` skill
(`.agents/skills/processwire-sequence/`).

## Structure

```
site/modules/Sequence/
├── Sequence.module.php   issue(), next(), peek(), current(), setCurrent(), counters(),
│                         format(), patternOf(), period(), validatePattern(); creates the table
└── Sequence.config.php   settings: default pattern, pattern per series, counters (read-only)
```

Table `sequence`: `name` (series, lowercase), `period` (`2026`, `2026-03` or `''`),
`value` (last number taken), `pattern` (last pattern used, for previews), primary key
`(name, period)`.

## Usage

```php
$sequence = $modules->get('Sequence');

// Invoice: the number is taken in the same transaction as the save
$number = $sequence->issue('invoice', function (string $number) use ($invoice) {
	$invoice->of(false);
	$invoice->invoices_number = $number;
	$invoice->invoices_status = 'issued';
	$invoice->save();
}, ['date' => $invoice->invoices_date, 'pattern' => '{Y}-{n:5}']);

$sequence->next('offer', ['pattern' => 'P-{Y}-{n:4}']);   // "P-2026-0007"
$sequence->peek('invoice');                               // preview, never saved
```

## Rules

- **Any number of series.** A series is a name (`invoice`, `offer`, `reclamation`,
  `invoice.shop2`); its row is created on first use. Use one series per document type, and
  more when the law requires separate numbering (per location, cash register, credit notes).
  Prefix series names with the feature's name only when two features could clash.
- **Gapless series use `issue()`.** The counter is incremented and `$save` runs in one
  transaction; a failed save rolls the number back. `next()` alone leaves a gap when the
  document isn't saved afterwards: fine for offers and orders, not for invoices.
- **Number at issue, not at create.** Drafts have no number. The feature gives the number
  when the document is issued (status change), and issued documents are never deleted: they
  are cancelled with a credit note (its own series). Otherwise numbers go missing.
- **Pass the document date.** `['date' => $doc->date]` picks the year/month of the series;
  an invoice dated 31 Dec issued on 2 Jan belongs to the old year. Default: now.
- **Pattern order:** the series' line in the module settings, else the `pattern` option the
  feature passes (its default), else the pattern last used for the series, else the default
  pattern setting (`{Y}-{n:5}`). Pass the same `pattern` everywhere the feature numbers.
  Tokens: `{n}`, `{n:5}`, `{Y}`, `{y}`, `{m}`; other text is literal (the prefix). `{m}`
  resets monthly, `{Y}`/`{y}` yearly, neither never. Changing which of those a pattern has
  starts a new counter.
- **Store the formatted number** in a text field on the record (the feature's own,
  e.g. `invoices_number`, unique per template where it matters). Don't recompute it from the
  counter; the pattern may change later.
- **`setCurrent()` is an admin operation** (continuing from an old system, fixing a mistake).
  It refuses to lower a counter without `force`. Don't expose it to ordinary roles: run it
  from the CLI or behind a superuser-only endpoint or ability.
- **Requires transactions** (InnoDB on MySQL/MariaDB; SQLite and PostgreSQL work). SQL is
  portable across the dialects of `$database`.
- **The table survives uninstall.** It holds issued numbers; drop it by hand if needed.
- **Never lock or count in PHP** (`max()` of existing numbers, `$counter++` in module config):
  that is how two users get the same number.
