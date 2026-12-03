---
name: processwire-spreadsheet
description: Workflows for the Spreadsheet module (site/modules/Spreadsheet), XLSX/CSV export of lists and validated imports of XLSX, CSV and ODS files with OpenSpout (streaming, flat memory) for this headless ProcessWire site. Use when a feature needs "export to Excel" or CSV of a list or report, an import of records from a spreadsheet (customers, products, price lists, opening balances…) with a dry run and errors per line, reading an uploaded spreadsheet, choosing column types (money, dates, booleans), a download or upload in Office/PWA, Excel showing wrong characters, separators or dates, CSV injection, an import that is slow, rejected or partly saved, or updating OpenSpout.
---

# Spreadsheets (Spreadsheet module)

## Source of truth

- `site/modules/Spreadsheet/AGENTS.md`: conventions and rules.
- `site/modules/Spreadsheet/API.md`: methods, column types, read values, import options and report, settings.
- `processwire-validation` skill: the rules an import uses.
- `processwire-api-router` skill: endpoints, uploads (`$files`), `_openapi.php`.
- `processwire-money` skill: amounts in exports and imports.

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **The module is generic.** Columns, mappings, rules and `save` belong to the feature
  (its module's `api/` or `abilities/`, or `site/api/`), never to Spreadsheet.
- **Exports show what the list shows**: same filters, same access, visible columns, labels
  with `__()`.
- **Imports are dry run, then commit.** Nothing is saved unless every row is valid; commit
  saves all rows in one transaction.
- **Access is a permission** on the endpoint's records (template access, or a permission
  such as `customer-import` created in a migration), not code in the endpoint.

---

## 1. Export a list (ApiRouter endpoint)

```php
<?php namespace ProcessWire;
// site/modules/Customers/api/export.get.php → GET /api/customers/export/?format=csv&q=…
/**
 * Export customers as XLSX or CSV
 */
$query = $modules->get('Validation')->validate($input->get->getArray(), [
	'format' => 'default:xlsx|in:xlsx,csv',
	'q'      => 'max:100',
]);

$selector = 'template=customer, sort=title';
if ($query['q']) $selector .= ', title|email%=' . $sanitizer->selectorValue($query['q']);

return $modules->get('Spreadsheet')->export($pages->findMany($selector), [
	'title'          => __('Name'),
	'email'          => __('Email'),
	'customer_group' => __('Group'),                                    // Page reference → title
	'balance'        => ['label' => __('Balance'), 'type' => 'money'],
	'created'        => ['label' => __('Created'), 'type' => 'date'],
	'active'         => ['label' => __('Active'), 'type' => 'boolean'],
], 'customers.' . $query['format']);
```

- Reuse the list endpoint's filter code (a shared function in the module) so the export
  matches what the user sees.
- `findMany()` keeps memory flat; `find()` loads every page.
- Computed columns: `'value' => fn(Page $p) => …`. Multi-language labels follow `?lang`.
- OpenAPI: document it in `_openapi.php` with an `operation` whose 200 response is
  `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` / `text/csv`.

**Office / PWA:** a GET download needs no CSRF token, so a link works (session cookie included,
cross-origin too):

```tsx
<a href={apiUrl("/api/customers/export/", { format: "xlsx", q: search })} download>
  {t("Export")}
</a>
```

## 2. Report or custom rows

Rows can be arrays from any query, a generator, or a mix:

```php
$rows = (function () use ($pages) {
	foreach ($pages->findMany('template=invoice, issued>=2026-01-01') as $invoice) {
		yield ['number' => $invoice->title, 'customer' => $invoice->customer, 'total' => $invoice->total, 'issued' => $invoice->getUnformatted('issued')];
	}
})();
return $spreadsheet->export($rows, [
	'number'   => ['label' => __('Invoice'), 'type' => 'string'],   // keep "00123" as text
	'customer' => __('Customer'),
	'total'    => ['label' => __('Total'), 'type' => 'money', 'currency' => 'EUR'],
	'issued'   => ['label' => __('Issued'), 'type' => 'date'],
], 'invoices-2026.xlsx', ['sheet' => __('Invoices')]);
```

To email it instead: `$file = $spreadsheet->write($rows, $columns);` then attach `$file`
with Mailer (it is deleted when the request ends). To keep it: `save($rows, $columns, $path)`.

## 3. Import (ApiRouter endpoint, dry run + commit)

One endpoint, called twice with the same file: first without `commit` (the report is shown
to the user), then with `commit=1`.

```php
<?php namespace ProcessWire;
// site/modules/Customers/api/import.post.php → POST /api/customers/import/ (multipart: file, commit)
/**
 * Import customers from XLSX, CSV or ODS: dry run, or commit=1 to save
 */
$upload = $files['file'][0] ?? null;
if (!$upload || !$upload['ok']) throw new ApiRouterException('Validation failed', 422, ['file' => __('Choose a file')]);
$body = $modules->get('Validation')->validate($body, ['commit' => 'default:0|boolean']);

$parent = $pages->get('template=customers');
return $modules->get('Spreadsheet')->import($upload['tmp_name'], [
	'columns'  => [__('Name') => 'title', __('Email') => 'email', __('Group') => 'group', 'Name' => 'title', 'Email' => 'email', 'Group' => 'group'],
	'prepare'  => function (array $row) use ($pages, $sanitizer) {
		// look up the group by title; the rule below checks the ID
		if (($row['group'] ?? null) !== null) $row['group'] = $pages->get('template=customer-group, title=' . $sanitizer->selectorValue($row['group']))->id ?: $row['group'];
		return $row;
	},
	'rules'    => [
		'title' => 'required|max:200',
		'email' => 'required|email|unique:customer,email',
		'group' => 'page:template=customer-group',
	],
	'required' => ['title', 'email'],
	'distinct' => ['email'],
	'save'     => function (array $data) use ($pages, $parent) {
		$page = $pages->newPage(['template' => 'customer', 'parent' => $parent]);
		$page->title = $data['title'];
		$page->email = $data['email'];
		$page->customer_group = $data['group'];
		$page->save();
	},
	'commit'   => $body['commit'],
]);
```

- **Header names:** map both the translated and the English headers, so files exported in
  any language import back. Provide a template: an export with no rows
  (`export([], $columns, 'customers-template.xlsx')`).
- **Updates instead of creates:** in `save`, find the existing page by a key column
  (`$pages->get("template=customer, code=…")`) and update it; drop `unique` for that key.
- **Amounts:** `'price' => 'required|numeric'`, then `$money->decimal($data['price'])`
  when saving. If European CSV files are expected, convert `"1.234,50"` in `prepare`.
- **Opening balances and other records that need an existing record:** look it up in
  `prepare` (by code) and validate the ID with `page:`.
- **Errors for one row** from `prepare`/`save`: `throw new WireException(__('…'))` → shown
  under `_row` for that line.
- Return the report as is; it is JSON with `ok`, `committed`, counts, `errors` and a
  translated `message`.

**Office:** a shared import dialog (`components/`): upload with `api.upload(path, form)`,
show `message` and the `errors` table (line, column, message), and on `ok` enable "Import",
which posts the same file with `commit=1`. Zod for the report:

```ts
const importReport = z.object({
  ok: z.boolean(), committed: z.boolean(),
  rows: z.number(), valid: z.number(), invalid: z.number(), saved: z.number(),
  errors: z.array(z.object({ line: z.number(), errors: z.record(z.string(), z.string()) })),
  message: z.string(),
})
```

## 4. Read a file yourself

For anything that isn't "validate and save each row" (a price list compared with current
prices, a bank statement matched to invoices):

```php
foreach ($spreadsheet->read($file, ['columns' => ['IBAN' => 'iban', 'Amount' => 'amount']]) as $line => $row) {
	// $row['amount'] is int or "123.45" (XLSX), or the typed text (CSV)
}
```

`headers($file)` returns the header row, for a screen that lets users map columns.

---

## Testing

```bash
.agents/skills/processwire-spreadsheet/scripts/spreadsheet-smoke-test.sh
```

Runs about 40 checks (XLSX and CSV writing and reading, column types, Pages as rows,
formula safety, encodings, format detection, import dry run, commit and rollback) through
ProcessWire with explicit options, so they pass with any settings. It saves nothing
(the rollback check writes cache rows inside a transaction that is rolled back).

## Debugging

| Symptom | Cause / fix |
|---|---|
| Excel shows `Ä` instead of `č` in a CSV | The CSV has no BOM (not written by this module) or was re-saved; exports here always add one |
| Excel puts a whole CSV row in one column | Region expects `;`: set the CSV delimiter to semicolon (and decimal comma), or export XLSX |
| Imported CSV has `Ð` / `?` in names | The file is not UTF-8: set `csvEncoding` (Windows-1250 / 1251 / 1252) |
| Dates show as numbers (`46000`) | Column type is `auto`/`number` with a timestamp: use `type => 'date'` |
| Leading zeros lost (`00123` → `123`) | Value was an int; use `type => 'string'` |
| Text starts with `'` in CSV | CSV injection guard for text starting with `= + - @`; XLSX has no guard because it doesn't need one |
| "Old Excel files (.xls) are not supported" | Binary `.xls`: save as `.xlsx` |
| "Missing columns: …" | Header row doesn't have a required key; check `columns` mapping and header spelling (case/spaces don't matter) |
| `unique` passes for duplicates in the file | `unique` only sees saved pages: add the key to `distinct` |
| Import is slow or times out | Large file in one request: lower `maxRows`, split the file, keep `save` light (no emails in `save`) |
| Rows saved although the import failed | DB not InnoDB, or a transaction was already open (then no rollback); check the `spreadsheet` log |

## Updating the library

```bash
ddev exec -d /var/www/html/site/modules/Spreadsheet composer update --no-dev
.agents/skills/processwire-spreadsheet/scripts/spreadsheet-smoke-test.sh
```

Commit `vendor/` and `composer.lock`.
