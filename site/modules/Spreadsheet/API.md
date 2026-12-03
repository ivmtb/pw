# Spreadsheet

The Spreadsheet module writes lists to XLSX or CSV and reads and imports XLSX, CSV and ODS
files, using [OpenSpout](https://github.com/openspout/openspout). Rows are streamed, so memory
stays flat for any number of rows. It is not autoloaded; get it when you need it:

```php
$spreadsheet = $modules->get('Spreadsheet'); // or wire()->modules->get('Spreadsheet')
```

Conventions: `AGENTS.md`. Workflows: the `processwire-spreadsheet` skill.

---

## Methods

| Method | Returns | Description |
|---|---|---|
| `export(iterable $rows, array $columns, string $filename = 'export.xlsx', array $options = [])` | `string` | Writes rows and returns the file contents with download headers, for ApiRouter endpoints. The extension sets the format (`xlsx` or `csv`) |
| `write(iterable $rows, array $columns, array $options = [])` | `string` | Writes rows to a temporary file and returns its path. The file is deleted when the request ends |
| `save(iterable $rows, array $columns, string $file, array $options = [])` | `string` | Writes rows to `$file` (format from its extension or `format`) and returns `$file` |
| `response(string $file, string $filename = '')` | `string` | Sets download headers for a written file and returns its contents |
| `read(string $file, array $options = [])` | `Generator<int, array>` | Line number => row keyed by header. See [Reading](#reading) |
| `headers(string $file, array $options = [])` | `string[]` | Header row of the file |
| `import(string $file, array $options = [])` | `array` | Validates every row (dry run) and optionally saves them all in one transaction. See [Import](#import) |
| `detectFormat(string $file)` | `string` | `'xlsx'`, `'ods'` or `'csv'` from the file's contents. Throws for old `.xls` files |
| `columns(array $columns)` | `array` | Normalized column definitions (what write() uses) |

Errors (unknown column type, unreadable file, unsupported format, missing sheet) throw
`WireException`. Messages meant for the user (old `.xls`, unreadable file, missing sheet)
are translatable.

## Writing

### Rows

Any iterable: an array, a `PageArray`, a generator. Each row is an array, a `Page`, a
`WireData` or any object. For a large export use `$pages->findMany()` or a generator, so
pages are not all loaded at once.

### Columns

```php
$columns = [
	'title'          => __('Name'),                                     // key => label
	'email'          => ['label' => __('Email'), 'type' => 'string'],
	'customer.title' => __('Customer'),                                 // dotted key follows references
	'total'          => ['label' => __('Total'), 'type' => 'money', 'currency' => 'EUR'],
	'qty'            => ['label' => __('Qty'), 'type' => 'number', 'decimals' => 3],
	'issued'         => ['label' => __('Issued'), 'type' => 'date'],
	'paid'           => ['label' => __('Paid'), 'type' => 'boolean'],
	'status'         => ['label' => __('Status'), 'value' => fn(Page $p) => $p->status_label],
];
```

| Key | Description |
|---|---|
| `label` | Header text. Pass it translated (`__()`) |
| `type` | `auto` (default), `string`, `integer`, `number`, `money`, `date`, `datetime`, `boolean` |
| `value` | `fn($row)` returning the value; instead of the key |
| `decimals` | Decimal places of `number` and `money` columns |
| `currency` | `money`: currency code shown after the amount, and its decimal places (Money module) |
| `format` | Excel number format code, overriding the type's (`'0.0%'`, `'#,##0.000'`) |
| `width` | Column width in characters; default: measured from the values (8–60) |

A column list (`[['key' => 'title', 'label' => 'Name'], …]`) works too, and its order is kept.

Values come from `$row[$key]` (arrays), `$page->getUnformatted($key)` (Pages: timestamps for
dates, decimal strings for Decimal fields) or `$object->get($key)` / `$object->$key`. Then:

| Value | Cell |
|---|---|
| `Page` | its title, or name |
| `PageArray`, other `WireArray`, array | items joined with `", "` |
| object with `__toString()` (multi-language values…) | the string |
| `bool` | Yes / No (translated) |
| `null`, `''` | empty |

| Type | XLSX cell | CSV text |
|---|---|---|
| `auto` | int/float → number, `DateTime` → date-time, other → text | as XLSX |
| `string` | text, always (even `"00123"` or `"=1+1"`) | text |
| `integer` | number, format `#,##0` | `1234` |
| `number` | number, format by `decimals` or General | `1234.5` |
| `money` | number, format `#,##0.00` (currency's decimals) + currency code if given | `1234.50` |
| `date` | date, `dateFormat` setting | `2026-12-03` |
| `datetime` | date-time, `dateTimeFormat` setting | `2026-12-03 14:30:00` |
| `boolean` | Yes / No | Yes / No |

Values that don't fit the type (text in a number column) are written as text.
`date`/`datetime` accept timestamps, `Y-m-d[ H:i[:s]]` strings and `DateTimeInterface`.

### Options

| Option | Default | Description |
|---|---|---|
| `format` | `xlsx` (write), extension (save) | `xlsx` or `csv` |
| `sheet` | `Sheet1` | Sheet name (cleaned, max 31 characters) |
| `header` | `true` | `false`: no header row (no frozen row, no filter either) |
| `filename` | `export` | Name of the temporary file (write) |
| `csvDelimiter`, `csvDecimalPoint`, `dateFormat`, `dateTimeFormat` | settings | As the settings below |

XLSX files get a bold, frozen header row with an autofilter, and column widths measured from
the values. CSV files are UTF-8 with a BOM (so Excel shows č, ć, đ correctly).

### Safety

- XLSX: strings are always text cells, never formulas.
- CSV: text starting with `=`, `+`, `-`, `@`, tab or CR gets a leading `'`, so a spreadsheet
  doesn't run it as a formula (CSV injection). Numbers are not changed.

## Reading

```php
foreach ($spreadsheet->read($file, ['columns' => ['E-mail' => 'email']]) as $line => $row) {
	// $line: row number in the sheet (header = 1); $row: ['Name' => 'Ana', 'email' => 'ana@x.rs', …]
}
```

| Option | Default | Description |
|---|---|---|
| `format` | detected | `xlsx`, `csv` or `ods`. Detected from the contents (uploads have no extension) |
| `sheet` | `0` | Sheet index (from 0) or name |
| `columns` | `[]` | Header => key. Headers match ignoring case and spaces; unmapped headers keep their text as the key |
| `csvDelimiter` | detected | Detected from the first line: `,` `;` tab `\|` |
| `csvEncoding` | setting | Encoding of a CSV that is not valid UTF-8 |

The first row is the header; empty header cells are skipped. Empty rows are skipped.

| Cell | Value |
|---|---|
| text | trimmed string (non-breaking spaces too) |
| empty | `null` |
| whole number | `int` |
| other number | decimal string, shortest exact form (`"12.9"`) |
| date | `'Y-m-d'`, or `'Y-m-d H:i:s'` with a time |
| boolean | `bool` |

CSV values are always strings: a CSV from a European Excel has `"1234,50"`. Convert it in
`prepare` if the import accepts it.

## Import

```php
$report = $spreadsheet->import($file, [
	'columns'  => ['Name' => 'title', 'E-mail' => 'email', 'Price' => 'price'],
	'rules'    => [
		'title' => 'required|max:200',
		'email' => 'required|email|unique:customer,email',
		'price' => 'required|numeric|min:0',
	],
	'distinct' => ['email'],
	'prepare'  => fn(array $row, int $line) => $row,
	'save'     => function (array $data, int $line) { /* create or update one page */ },
	'commit'   => (bool) ($body['commit'] ?? false),
]);
```

| Option | Default | Description |
|---|---|---|
| `columns` | `[]` | Header => key, as in read() |
| `rules` | `[]` | Validation module rules per key (`processwire-validation` skill). Only keys with rules reach `save`, cast by their type rule |
| `messages` | `[]` | Custom Validation messages |
| `prepare` | none | `fn(array $row, int $line): array`, runs before validation (look up page IDs by code, normalize values). Throw `WireException` to fail the row |
| `distinct` | `[]` | Keys whose values must not repeat in the file (trimmed, case-insensitive). `unique` rules only see saved pages, not the other rows |
| `required` | keys with a `required` rule | Headers or keys that must be in the header row; checked before any row. Not inferred when `prepare` is given |
| `save` | none | `fn(array $data, int $line)`, saves one row. Required with `commit` |
| `commit` | `false` | `false`: dry run, nothing is saved |
| `maxRows` | setting | Most data rows; a larger file is rejected before saving |
| `maxErrors` | `100` | Most invalid lines listed in `errors` (the `invalid` count stays exact) |
| `format`, `sheet`, `csvDelimiter`, `csvEncoding` | | As in read() |

Flow: header check → every row: `prepare`, `rules`, `distinct` → if any row is invalid,
stop (nothing saved) → dry run: stop → commit: read the file again, validate each row and
call `save` inside one database transaction; any exception rolls everything back.

Report:

```php
[
	'ok' => false,           // true: dry run found no errors, or commit saved every row
	'committed' => false,    // true: rows were saved
	'rows' => 3,             // data rows read
	'valid' => 1,
	'invalid' => 2,
	'saved' => 0,
	'errors' => [            // first maxErrors invalid lines
		['line' => 3, 'errors' => ['email' => 'Must be a valid email address', 'qty' => 'Must be a whole number']],
		['line' => 4, 'errors' => ['email' => 'Same value as line 2']],
	],
	'message' => '2 rows have errors. Nothing was imported.',   // translated, for display
]
```

`errors` are keyed by row key, or `_row` for a `WireException` from `prepare` or `save`.
Other exceptions show a generic message and are logged to the `spreadsheet` log. The
transaction covers the database only: files a `save` adds are not removed on rollback.

## Settings

Modules → Configure → Spreadsheet. Every setting can be passed as an option of the same name.

| Setting | Default | Description |
|---|---|---|
| `csvDelimiter` | `,` | Delimiter of exported CSV: `,` `;` or `tab` |
| `csvDecimalPoint` | `.` | Decimal point of numbers in exported CSV: `.` or `,` |
| `csvEncoding` | `Windows-1250` | Encoding of imported CSV that is not valid UTF-8 |
| `dateFormat` | `dd.mm.yyyy` | Excel format code of `date` cells |
| `dateTimeFormat` | `dd.mm.yyyy hh:mm` | Excel format code of `datetime` cells (and dates in `auto` columns) |
| `maxRows` | `10000` | Most data rows per import |
