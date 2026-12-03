# Spreadsheet

Utility module: XLSX/CSV export of any list and validated imports of XLSX, CSV and ODS files,
using [OpenSpout](https://github.com/openspout/openspout) (streaming, flat memory). It has no
schema, endpoints, abilities or hooks of its own, and does not follow the Blueprint structure.
Features call it from their own endpoints and abilities.

Full PHP API: [API.md](API.md). Workflows (export endpoint, import endpoint with dry run,
Office download and upload, testing, updating the library): the `processwire-spreadsheet`
skill (`.agents/skills/processwire-spreadsheet/`).

## Structure

```
site/modules/Spreadsheet/
├── Spreadsheet.module.php   export(), write(), save(), response(), read(), headers(), import(),
│                            detectFormat(), columns()
├── Spreadsheet.config.php   settings: CSV delimiter/decimal point/encoding, date formats, import limit
├── composer.json            openspout/openspout, only for updating vendor/
└── vendor/                  openspout/openspout, committed to git
```

## Usage

```php
$spreadsheet = $modules->get('Spreadsheet');

// Export endpoint: site/modules/Customers/api/export.get.php
return $spreadsheet->export($pages->findMany('template=customer, sort=title'), [
	'title'   => __('Name'),
	'email'   => __('Email'),
	'balance' => ['label' => __('Balance'), 'type' => 'money'],
	'created' => ['label' => __('Created'), 'type' => 'date'],
], 'customers.xlsx');

// Import endpoint: dry run first, then the same file with commit
$report = $spreadsheet->import($files['file'][0]['tmp_name'], [
	'columns'  => ['Name' => 'title', 'E-mail' => 'email'],
	'rules'    => ['title' => 'required|max:200', 'email' => 'required|email|unique:customer,email'],
	'distinct' => ['email'],
	'save'     => fn(array $data) => $pages->add('customer', '/customers/', $data),
	'commit'   => (bool) ($body['commit'] ?? false),
]);
return $report;
```

## Rules

- **Generic only.** Nothing about customers, products or any feature goes in this module.
  An export's columns and an import's mapping, rules and `save` live in the feature's module
  (its `api/` endpoints or abilities), or in `site/api/`.
- **One way to export a list.** Export the same records the list shows: build the selector
  from the same filters the front end sends, with access checks as in any endpoint
  (`$pages->find()` respects view access; check `$page->viewable()` for anything else).
  Columns are the visible table columns, labels translated with `__()` (`?lang` applies).
- **Large exports:** pass `$pages->findMany()` or a generator, not `find()` of everything.
  The writer streams, so memory is set by how rows are loaded, not by the file.
- **Imports are two calls:** a dry run (`commit` false) that returns the report, shown to the
  user, then the same file with `commit` true. Commit re-validates every row; nothing is
  saved if any row is invalid, and `save` runs in one transaction.
- **Validation is the Validation module's.** Rules are the same rule strings as endpoints
  (`page:selector`, `unique:template,field`); `distinct` covers duplicates within the file.
  Lookups (a customer by code, a category by name) go in `prepare`, which may throw
  `WireException` to fail the row.
- **`save` creates or updates one record.** Throw `WireException` for a message the user
  should see. Files added by `save` are not removed by a rollback.
- **Money and numbers:** `money` columns write decimal strings as numbers with the currency's
  decimals. Imported numbers arrive as int or decimal strings (`"12.9"`); CSV values are
  strings as typed (`"1234,50"`), so convert in `prepare` when the import accepts them, and
  compute with the Money module.
- **No formulas.** XLSX strings are text cells; CSV text that starts with `= + - @` gets a
  leading `'` (CSV injection). Don't build formula cells from user data.
- **Limits:** imports run within one request (`maxRows` setting, default 10 000). There is no
  job queue; split larger files.
- **Errors are loud:** an unknown column type, unreadable file, old `.xls` or missing sheet
  throws `WireException` (messages for users are translated).

## Settings

Modules → Configure → Spreadsheet: CSV delimiter and decimal point for exports (Excel in
most of Europe expects `;` and `,`), encoding of imported CSV that is not UTF-8 (default
Windows-1250), Excel date and date-time format codes, most rows per import.

## Testing

```bash
.agents/skills/processwire-spreadsheet/scripts/spreadsheet-smoke-test.sh
```

## Updating the library

```bash
ddev exec -d /var/www/html/site/modules/Spreadsheet composer update --no-dev
```

Then run the smoke test and commit `vendor/` and `composer.lock`. `composer.json` sets the
platform to PHP 8.2, the module's minimum.
