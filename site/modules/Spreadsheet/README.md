# Spreadsheet

Exports lists to Excel (XLSX) or CSV, and imports XLSX, CSV and ODS files with every row
checked before anything is saved. It uses the [OpenSpout](https://github.com/openspout/openspout)
library, which writes and reads row by row, so a file with 100 000 rows needs no more memory
than one with 100.

```php
$spreadsheet = $modules->get('Spreadsheet');

// Download a list as Excel
return $spreadsheet->export($customers, [
	'title'   => 'Name',
	'balance' => ['label' => 'Balance', 'type' => 'money'],
	'created' => ['label' => 'Created', 'type' => 'date'],
], 'customers.xlsx');

// Check an uploaded file, then import it
$report = $spreadsheet->import($file, [
	'rules'  => ['Name' => 'required', 'Email' => 'required|email'],
	'save'   => fn(array $row) => /* create the record */,
	'commit' => false, // true to save
]);
```

Excel files get a bold header row that stays visible while scrolling, filters on every
column, sensible column widths, and real numbers and dates that Excel can sum, sort and
filter.

An import first checks every row with the Validation module and reports what's wrong, line
by line (`line 14: Email: must be a valid email address`). The file is saved only when every
row is valid, and then all rows are saved together, or none.

The module has no screens or endpoints of its own: each feature adds its own export and
import endpoints and decides what the columns are.

## Install

Modules → Refresh → install **Spreadsheet**. The library is included in the module's
`vendor/` folder, so there is nothing else to install on any server. Imports need the
Validation module.

## Settings

Modules → Configure → Spreadsheet:

- **CSV:** delimiter and decimal point of exported CSV (Excel in most of Europe expects `;`
  and a decimal comma), and the encoding of imported CSV files that aren't UTF-8.
- **XLSX:** date and date-time formats.
- **Import:** the most rows one import accepts.

See `AGENTS.md` for conventions and `API.md` for the PHP API.
