<?php

namespace ProcessWire;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV\Options as CsvReaderOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\CSV\Options as CsvWriterOptions;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options as XlsxWriterOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Spreadsheet
 *
 * XLSX/CSV export of any list and import of rows checked by the Validation module, with
 * OpenSpout (streaming: memory stays flat for large files). Utility module: no schema, no
 * endpoints. Features call it from their own endpoints and abilities.
 *
 *   Spreadsheet.module.php   module class (this file)
 *   Spreadsheet.config.php   settings: CSV delimiter/decimal point/encoding, date formats, import limit
 *   composer.json            openspout/openspout, used only to update vendor/
 *   vendor/                  openspout/openspout, committed
 *
 * Usage
 * ─────────────────────────────────────────────────────────────────────
 *   $spreadsheet = $modules->get('Spreadsheet');
 *
 *   // Export (ApiRouter endpoint): rows are arrays, Pages or any objects
 *   return $spreadsheet->export($pages->find('template=customer'), [
 *   	'title'   => __('Name'),
 *   	'email'   => __('Email'),
 *   	'balance' => ['label' => __('Balance'), 'type' => 'money'],
 *   	'created' => ['label' => __('Created'), 'type' => 'date'],
 *   ], 'customers.xlsx');
 *
 *   // Read: line number => row keyed by header
 *   foreach ($spreadsheet->read($file) as $line => $row) { … }
 *
 *   // Import: validate every row (dry run), then save all rows or none
 *   $report = $spreadsheet->import($file, [
 *   	'columns' => ['Name' => 'title', 'E-mail' => 'email'],
 *   	'rules'   => ['title' => 'required|max:100', 'email' => 'required|email|unique:customer,email'],
 *   	'distinct' => ['email'],
 *   	'save'    => fn(array $data, int $line) => …,
 *   	'commit'  => false,
 *   ]);
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property string $csvDelimiter CSV field delimiter: ',' ';' or "\t"
 * @property string $csvDecimalPoint Decimal point of numbers in exported CSV: '.' or ','
 * @property string $csvEncoding Encoding of imported CSV files that are not UTF-8, e.g. 'Windows-1250'
 * @property string $dateFormat Excel number format of date cells, e.g. 'dd.mm.yyyy'
 * @property string $dateTimeFormat Excel number format of date-time cells, e.g. 'dd.mm.yyyy hh:mm'
 * @property int $maxRows Most data rows import() accepts
 *
 */
class Spreadsheet extends WireData implements Module, ConfigurableModule {

	/** Formats this module reads (write: xlsx, csv) */
	const formats = ['xlsx', 'csv', 'ods'];

	/** Column types for write() */
	const types = ['auto', 'string', 'integer', 'number', 'money', 'date', 'datetime', 'boolean'];

	/** @var WireTempDir[] Temp dirs of written files, kept until the request ends */
	protected array $tempDirs = [];

	public static function getModuleInfo(): array {
		return [
			'title' => 'Spreadsheet',
			'version' => 100,
			'summary' => 'XLSX/CSV export of lists and validated imports (OpenSpout)',
			'author' => 'Ivan Milincic',
			'icon' => 'table',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2'],
		];
	}

	public function __construct() {
		parent::__construct();
		$this->loadVendor();
	}

	// ─── Export ───────────────────────────────────────────────────────────

	/**
	 * Write rows to a temporary XLSX or CSV file and return its path
	 *
	 * The file is deleted when the request ends: send it with response(), attach it to an
	 * email, or copy it. To keep a file, use save().
	 *
	 * @param iterable $rows Arrays, Pages, WireData or other objects (PageArray, generator, array…)
	 * @param array $columns Key => label, or key => ['label', 'type', 'value', 'width', 'decimals', 'currency', 'format']
	 * @param array $options `format` ('xlsx' default, or 'csv'), `sheet` (sheet name), `header` (false: no header row),
	 *  `filename` (name of the temp file), and the settings: `csvDelimiter`, `csvDecimalPoint`, `dateFormat`, `dateTimeFormat`
	 * @return string Path of the written file
	 * @throws WireException Invalid columns or options
	 *
	 */
	public function write(iterable $rows, array $columns, array $options = []): string {
		$format = strtolower((string) ($options['format'] ?? 'xlsx'));
		$filename = basename((string) ($options['filename'] ?? 'export')) ?: 'export';
		if (!str_ends_with(strtolower($filename), ".$format")) $filename .= ".$format";
		$tempDir = $this->wire()->files->tempDir('Spreadsheet');
		$this->tempDirs[] = $tempDir;
		return $this->save($rows, $columns, $tempDir->get() . $filename, ['format' => $format] + $options);
	}

	/**
	 * Write rows to a file that stays (path of your choice)
	 *
	 * @param iterable $rows
	 * @param array $columns As in write()
	 * @param string $file Path to write; format from its extension unless `format` is given
	 * @param array $options As in write()
	 * @return string $file
	 * @throws WireException
	 *
	 */
	public function save(iterable $rows, array $columns, string $file, array $options = []): string {
		$options = $this->options($options);
		$format = strtolower((string) ($options['format'] ?? pathinfo($file, PATHINFO_EXTENSION)));
		if (!in_array($format, ['xlsx', 'csv'], true)) {
			throw new WireException("Spreadsheet: cannot write '$format' (xlsx or csv)");
		}
		$columns = $this->columns($columns);
		$csv = $format === 'csv';

		if ($csv) {
			$writerOptions = new CsvWriterOptions();
			$writerOptions->FIELD_DELIMITER = $this->delimiter($options['csvDelimiter']);
			$writerOptions->SHOULD_ADD_BOM = true; // Excel reads UTF-8 only with a BOM
			$writer = new CsvWriter($writerOptions);
		} else {
			$writerOptions = new XlsxWriterOptions();
			$workDir = $this->wire()->files->tempDir('Spreadsheet');
			$this->tempDirs[] = $workDir;
			$writerOptions->setTempFolder($workDir->get());
			$writer = new XlsxWriter($writerOptions);
		}

		try {
			$writer->openToFile($file);
			$sheet = $csv ? null : $writer->getCurrentSheet();
			if ($sheet && ($options['sheet'] ?? '') !== '') $sheet->setName($this->sheetName((string) $options['sheet']));

			$styles = $csv ? [] : $this->styles($columns, $options);
			$widths = [];
			$header = ($options['header'] ?? true) !== false;
			$count = 0;

			if ($header) {
				$labels = [];
				foreach ($columns as $i => $column) {
					$labels[] = new Cell\StringCell($csv ? $this->csvSafe($column['label']) : $column['label'], null);
					$widths[$i] = mb_strlen($column['label']);
				}
				$writer->addRow(new Row($labels, $csv ? null : (new Style())->setFontBold()));
			}

			foreach ($rows as $row) {
				$cells = [];
				foreach ($columns as $i => $column) {
					$value = $this->cellValue($column, $this->valueOf($row, $column));
					if ($csv) {
						$cells[] = new Cell\StringCell($this->csvString($value, $column, $options), null);
					} else {
						$cells[] = $this->cell($value, $column, $styles[$i] ?? null);
						$widths[$i] = max($widths[$i] ?? 0, $this->displayWidth($value, $column));
					}
				}
				$writer->addRow(new Row($cells));
				$count++;
			}

			if ($sheet) {
				foreach ($columns as $i => $column) {
					$width = $column['width'] ?? min(60, max(8, ($widths[$i] ?? 8) + 2));
					$sheet->setColumnWidth((float) $width, $i + 1);
				}
				if ($header) {
					$sheet->setSheetView((new SheetView())->setTabSelected(true)->setFreezeRow(2));
					if ($count && count($columns)) $sheet->setAutoFilter(new AutoFilter(0, 1, count($columns) - 1, $count + 1));
				}
			}
			$writer->close();
		} catch (OpenSpoutException $e) {
			$writer->close();
			throw new WireException('Spreadsheet: ' . $e->getMessage());
		}

		return $file;
	}

	/**
	 * Write rows and return them as a download, for ApiRouter endpoints
	 *
	 * `return $spreadsheet->export($rows, $columns, 'customers.xlsx');` The extension of the
	 * file name sets the format (xlsx or csv).
	 *
	 * @param iterable $rows
	 * @param array $columns As in write()
	 * @param string $filename File name shown to the user, e.g. 'customers.xlsx' or 'customers.csv'
	 * @param array $options As in write()
	 * @return string File contents (headers are set)
	 *
	 */
	public function export(iterable $rows, array $columns, string $filename = 'export.xlsx', array $options = []): string {
		$format = strtolower(pathinfo($filename, PATHINFO_EXTENSION)) ?: 'xlsx';
		if ($format !== 'csv') $format = 'xlsx';
		$file = $this->write($rows, $columns, ['format' => $format] + $options);
		return $this->response($file, $filename);
	}

	/**
	 * Set download headers for a written file and return its contents, for ApiRouter endpoints
	 *
	 * ApiRouter sends a returned string as is: `return $spreadsheet->response($file, 'report.xlsx');`
	 *
	 * @param string $file Path from write() or save()
	 * @param string $filename File name shown to the user
	 * @return string File contents
	 * @throws WireException File missing
	 *
	 */
	public function response(string $file, string $filename = ''): string {
		if (!is_file($file)) throw new WireException('Spreadsheet: file to send does not exist');
		$filename = $filename !== '' ? $filename : basename($file);
		$csv = strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'csv';
		$ascii = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: ($csv ? 'export.csv' : 'export.xlsx');
		header('Content-Type: ' . ($csv ? 'text/csv; charset=utf-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
		header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
		header('Content-Length: ' . filesize($file));
		header('Cache-Control: private, no-store');
		return (string) file_get_contents($file);
	}

	// ─── Read ─────────────────────────────────────────────────────────────

	/**
	 * Read a spreadsheet row by row: line number => row keyed by header
	 *
	 * The first row is the header. Header cells are trimmed; `columns` maps them to keys
	 * (case and spaces ignored), headers without a mapping keep their text as the key, empty
	 * headers are skipped. Values: strings trimmed, empty cells null, numbers as int or as
	 * a decimal string ("12.5"), dates as 'Y-m-d' or 'Y-m-d H:i:s', booleans as bool. Empty
	 * rows are skipped. Line numbers are the sheet's row numbers (the header is line 1).
	 *
	 * @param string $file Path of an XLSX, CSV or ODS file (e.g. an upload's `tmp_name`)
	 * @param array $options `format` (default: detected from the contents), `sheet` (index from 0, or name; default first),
	 *  `columns` (header => key), `csvDelimiter` (default: detected), `csvEncoding` (for files that are not UTF-8)
	 * @return \Generator<int, array>
	 * @throws WireException Unreadable file, unsupported format, missing sheet
	 *
	 */
	public function read(string $file, array $options = []): \Generator {
		$options = $this->options($options);
		$format = strtolower((string) ($options['format'] ?? '')) ?: $this->detectFormat($file);
		$map = [];
		foreach ((array) ($options['columns'] ?? []) as $header => $key) $map[$this->headerKey((string) $header)] = (string) $key;

		$reader = $this->reader($file, $format, $options);
		try {
			$sheet = $this->sheet($reader, $options['sheet'] ?? 0);
			$keys = null;
			$line = 0;
			foreach ($sheet->getRowIterator() as $row) {
				$line++;
				$values = $row->toArray();
				if ($keys === null) {
					$keys = [];
					foreach ($values as $i => $header) {
						$header = trim((string) $this->readValue($header));
						if ($header === '') continue;
						$keys[$i] = $map[$this->headerKey($header)] ?? $header;
					}
					continue;
				}
				$data = [];
				$empty = true;
				foreach ($keys as $i => $key) {
					$value = $this->readValue($values[$i] ?? null);
					if ($value !== null) $empty = false;
					$data[$key] = $value;
				}
				if (!$empty) yield $line => $data;
			}
		} catch (OpenSpoutException $e) {
			throw new WireException('Spreadsheet: ' . $e->getMessage());
		} finally {
			$reader->close();
		}
	}

	/**
	 * Header row of a spreadsheet (trimmed texts, empty headers left out)
	 *
	 * For an import screen that maps the file's columns before importing.
	 *
	 * @param string $file
	 * @param array $options `format`, `sheet`, `csvDelimiter`, `csvEncoding` as in read()
	 * @return string[]
	 *
	 */
	public function headers(string $file, array $options = []): array {
		$options = $this->options($options);
		$reader = $this->reader($file, strtolower((string) ($options['format'] ?? '')) ?: $this->detectFormat($file), $options);
		try {
			foreach ($this->sheet($reader, $options['sheet'] ?? 0)->getRowIterator() as $row) {
				$headers = array_map(fn($v) => trim((string) $this->readValue($v)), $row->toArray());
				return array_values(array_filter($headers, fn($h) => $h !== ''));
			}
			return [];
		} catch (OpenSpoutException $e) {
			throw new WireException('Spreadsheet: ' . $e->getMessage());
		} finally {
			$reader->close();
		}
	}

	/**
	 * Format of a file from its contents: 'xlsx', 'ods' or 'csv'
	 *
	 * Uploads have no extension in `tmp_name`, so the contents decide.
	 *
	 * @param string $file
	 * @return string
	 * @throws WireException Unreadable file, or an old binary .xls
	 *
	 */
	public function detectFormat(string $file): string {
		$head = is_file($file) && is_readable($file) ? (string) file_get_contents($file, false, null, 0, 100) : null;
		if ($head === null) throw new WireException('Spreadsheet: file is missing or not readable');
		if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
			throw new WireException($this->_('Old Excel files (.xls) are not supported. Save the file as .xlsx and try again.'));
		}
		if (str_starts_with($head, "PK\x03\x04")) {
			return str_contains($head, 'application/vnd.oasis.opendocument.spreadsheet') ? 'ods' : 'xlsx';
		}
		return 'csv';
	}

	// ─── Import ───────────────────────────────────────────────────────────

	/**
	 * Validate every row of a file, and save them all when asked and none is invalid
	 *
	 * Without `commit` (dry run) nothing is saved: the report lists the errors per line, for
	 * the user to fix the file. With `commit` the rows are validated first; if any row is
	 * invalid nothing is saved, otherwise every row is passed to `save` inside one database
	 * transaction, rolled back when `save` throws.
	 *
	 * Errors are keyed by row key (`email`), or `_row` for a WireException thrown by
	 * `prepare` or `save` (its message is shown; other exceptions show a generic message and
	 * are logged to the `spreadsheet` log).
	 *
	 * @param string $file Path of an XLSX, CSV or ODS file
	 * @param array $options
	 *  - `columns` (array): header => key, as in read()
	 *  - `rules` (array): Validation rules per key; only keys with rules are passed to `save`
	 *  - `messages` (array): custom Validation messages
	 *  - `prepare` (callable): fn(array $row, int $line): array, changes a row before validation (look up IDs, split names…)
	 *  - `distinct` (string[]): keys whose values must not repeat within the file (case-insensitive)
	 *  - `required` (string[]): headers or keys that must be in the header row (default: keys with a `required` rule)
	 *  - `save` (callable): fn(array $data, int $line): mixed, saves one validated row; required for commit
	 *  - `commit` (bool): false (default) = dry run
	 *  - `maxRows` (int): most data rows (default: setting)
	 *  - `maxErrors` (int): stop listing errors after this many invalid lines (default 100; the count stays exact)
	 *  - `format`, `sheet`, `csvDelimiter`, `csvEncoding`: as in read()
	 * @return array{ok: bool, committed: bool, rows: int, valid: int, invalid: int, saved: int, errors: list<array{line: int, errors: array<string, string>}>, message: string}
	 * @throws WireException Invalid options or an unreadable file
	 *
	 */
	public function import(string $file, array $options = []): array {
		$options = $this->options($options);
		$commit = !empty($options['commit']);
		$rules = (array) ($options['rules'] ?? []);
		$save = $options['save'] ?? null;
		$prepare = $options['prepare'] ?? null;
		if ($commit && !is_callable($save)) throw new WireException("Spreadsheet: import() needs a 'save' callable to commit");
		if ($prepare !== null && !is_callable($prepare)) throw new WireException("Spreadsheet: 'prepare' must be callable");
		$maxRows = (int) ($options['maxRows'] ?? $this->maxRows) ?: 10000;
		$maxErrors = max(1, (int) ($options['maxErrors'] ?? 100));

		$report = ['ok' => false, 'committed' => false, 'rows' => 0, 'valid' => 0, 'invalid' => 0, 'saved' => 0, 'errors' => [], 'message' => ''];

		// Header check: columns that must be there
		$missing = $this->missingColumns($file, $options, $rules);
		if ($missing) {
			$report['message'] = sprintf($this->_('Missing columns: %s'), implode(', ', $missing));
			return $report;
		}

		// Pass 1: validate every row
		$validation = $rules ? $this->wire()->modules->get('Validation') : null;
		$seen = [];
		foreach ($this->read($file, $options) as $line => $row) {
			if (++$report['rows'] > $maxRows) {
				$report['rows'] = $maxRows;
				$report['message'] = sprintf($this->_('The file has more than %d rows. Split it into smaller files.'), $maxRows);
				$report['errors'] = [];
				return $report;
			}
			$errors = [];
			try {
				if ($prepare) $row = $this->prepareRow($prepare, $row, $line);
				if ($validation) $errors = $validation->check($row, $rules, (array) ($options['messages'] ?? []));
			} catch (WireException $e) {
				$errors = ['_row' => $e->getMessage()];
			}
			foreach ((array) ($options['distinct'] ?? []) as $key) {
				$value = $row[$key] ?? null;
				if ($value === null || $value === '' || isset($errors[$key])) continue;
				$norm = mb_strtolower(trim((string) $value));
				if (isset($seen[$key][$norm])) {
					$errors[$key] = sprintf($this->_('Same value as line %d'), $seen[$key][$norm]);
				} else {
					$seen[$key][$norm] = $line;
				}
			}
			if ($errors) {
				$report['invalid']++;
				if (count($report['errors']) < $maxErrors) $report['errors'][] = ['line' => $line, 'errors' => $errors];
			} else {
				$report['valid']++;
			}
		}
		unset($seen);

		if (!$report['rows']) {
			$report['message'] = $this->_('The file has no data rows.');
			return $report;
		}
		if ($report['invalid']) {
			$report['message'] = sprintf($this->_n('%d row has errors. Nothing was imported.', '%d rows have errors. Nothing was imported.', $report['invalid']), $report['invalid']);
			return $report;
		}
		if (!$commit) {
			$report['ok'] = true;
			$report['message'] = sprintf($this->_n('%d row is ready to import.', '%d rows are ready to import.', $report['rows']), $report['rows']);
			return $report;
		}

		// Pass 2: save every row in one transaction
		$database = $this->wire()->database;
		$transaction = $database->supportsTransaction() && !$database->inTransaction();
		if ($transaction) $database->beginTransaction();
		$line = 0;
		try {
			foreach ($this->read($file, $options) as $line => $row) {
				if ($prepare) $row = $this->prepareRow($prepare, $row, $line);
				$data = $validation ? $validation->make($row, $rules, (array) ($options['messages'] ?? [])) : null;
				if ($data) {
					$data->validate();
					if ($data->fails()) {
						throw new WireException($this->_('Row changed after validation'));
					}
					$data = $data->getValidData();
				} else {
					$data = $row;
				}
				$save($data, $line);
				$report['saved']++;
			}
			if ($transaction) $database->commit();
		} catch (\Throwable $e) {
			if ($transaction) $database->rollBack();
			$message = $e instanceof WireException ? $e->getMessage() : $this->_('The row could not be saved');
			$this->wire()->log->save('spreadsheet', "Import failed at line $line: " . $e->getMessage());
			$report['saved'] = $transaction ? 0 : $report['saved'];
			$report['errors'] = [['line' => $line, 'errors' => ['_row' => $message]]];
			$report['message'] = $transaction
				? sprintf($this->_('Line %d could not be saved. Nothing was imported.'), $line)
				: sprintf($this->_('Line %d could not be saved. Rows before it were imported.'), $line);
			return $report;
		}

		$report['ok'] = true;
		$report['committed'] = true;
		$report['message'] = sprintf($this->_n('%d row imported.', '%d rows imported.', $report['saved']), $report['saved']);
		return $report;
	}

	// ─── Columns and cells ────────────────────────────────────────────────

	/**
	 * Normalized column definitions: list of ['key', 'label', 'type', …]
	 *
	 * @param array $columns key => label | key => [...] | list of ['key' => …, 'label' => …]
	 * @return array
	 * @throws WireException Invalid type or value
	 *
	 */
	public function columns(array $columns): array {
		$list = [];
		foreach ($columns as $key => $column) {
			if (is_string($column)) $column = ['label' => $column];
			if (!is_array($column)) throw new WireException("Spreadsheet: column '$key' must be a label or an array");
			if (!isset($column['key'])) {
				if (is_int($key) && !isset($column['value'])) throw new WireException('Spreadsheet: a column in a list needs a key or a value');
				$column['key'] = is_int($key) ? null : $key;
			}
			$column['label'] = (string) ($column['label'] ?? $column['key'] ?? '');
			$column['type'] = $column['type'] ?? 'auto';
			if (!in_array($column['type'], self::types, true)) {
				throw new WireException("Spreadsheet: unknown column type '$column[type]' (" . implode(', ', self::types) . ')');
			}
			if (isset($column['value']) && !is_callable($column['value'])) {
				throw new WireException("Spreadsheet: 'value' of column '$column[label]' must be callable");
			}
			$list[] = $column;
		}
		return $list;
	}

	/**
	 * Raw value of a column in a row: `value` callable, array key, or object property
	 *
	 * Pages give unformatted values ($page->getUnformatted()), so dates are timestamps and
	 * decimals are strings. Dotted keys follow references: 'customer.title'.
	 *
	 */
	protected function valueOf(mixed $row, array $column): mixed {
		if (isset($column['value'])) return $column['value']($row);
		$key = (string) $column['key'];
		foreach (explode('.', $key) as $part) {
			if (is_array($row)) $row = $row[$part] ?? null;
			elseif ($row instanceof Page) $row = $row->id ? $row->getUnformatted($part) : null;
			elseif ($row instanceof WireData) $row = $row->get($part);
			elseif (is_object($row)) $row = $row->$part ?? null;
			else return null;
		}
		return $row;
	}

	/**
	 * Value converted for a cell by column type: string, int, float, bool, DateTimeImmutable or null
	 *
	 */
	protected function cellValue(array $column, mixed $value): mixed {
		$value = $this->scalar($value);
		if ($value === null || $value === '') return null;
		switch ($column['type']) {
			case 'string':
				return is_bool($value) ? $this->yesNo($value) : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i:s') : (string) $value);
			case 'integer':
			case 'number':
			case 'money':
				return is_numeric($value) ? $value + 0 : (string) $value;
			case 'date':
				return $this->date($value)?->setTime(0, 0) ?? (string) $value;
			case 'datetime':
				return $this->date($value) ?? (string) $value;
			case 'boolean':
				return $this->yesNo((bool) $value);
		}
		// auto
		if (is_bool($value)) return $this->yesNo($value);
		if (is_int($value) || is_float($value) || $value instanceof \DateTimeInterface) return $value;
		return (string) $value;
	}

	/**
	 * Objects to scalars: Page → title (or name), WireArray → "a, b", Stringable → string
	 *
	 */
	protected function scalar(mixed $value): mixed {
		if ($value === null || is_scalar($value) || $value instanceof \DateTimeInterface) return $value;
		if ($value instanceof NullPage) return null;
		if ($value instanceof Page) {
			$title = (string) $value->getUnformatted('title');
			return $title !== '' ? $title : $value->name;
		}
		if ($value instanceof WireArray) {
			$items = [];
			foreach ($value as $item) {
				$item = $this->scalar($item);
				if ($item instanceof \DateTimeInterface) $item = $item->format('Y-m-d');
				if ($item !== null && $item !== '') $items[] = is_bool($item) ? $this->yesNo($item) : (string) $item;
			}
			return implode(', ', $items);
		}
		if (is_array($value)) return implode(', ', array_map(fn($v) => (string) $this->scalar($v), $value));
		if ($value instanceof \Stringable || method_exists($value, '__toString')) return (string) $value;
		return null;
	}

	/**
	 * XLSX cell; strings are always text cells, never formulas
	 *
	 */
	protected function cell(mixed $value, array $column, ?Style $style): Cell {
		$auto = $column['type'] === 'auto';
		if ($value === null) return new Cell\EmptyCell(null, null);
		if (is_int($value) || is_float($value)) return new Cell\NumericCell($value, $auto ? null : $style);
		if ($value instanceof \DateTimeInterface) return new Cell\DateTimeCell($value, $style);
		return new Cell\StringCell((string) $value, null);
	}

	/**
	 * Cell styles per column (number and date formats)
	 *
	 */
	protected function styles(array $columns, array $options): array {
		$styles = [];
		foreach ($columns as $i => $column) {
			$format = $column['format'] ?? match ($column['type']) {
				'integer' => '#,##0',
				'number' => isset($column['decimals']) ? $this->numberFormat((int) $column['decimals']) : null,
				'money' => $this->numberFormat($this->moneyScale($column))
					. (($column['currency'] ?? '') !== '' ? ' "' . str_replace('"', '', (string) $column['currency']) . '"' : ''),
				'date' => $options['dateFormat'],
				'datetime' => $options['dateTimeFormat'],
				default => null,
			};
			// auto: the style is used only for date cells, which need a format to show as dates
			if ($format === null && $column['type'] === 'auto') $format = $options['dateTimeFormat'];
			if ($format !== null) $styles[$i] = (new Style())->setFormat($format);
		}
		return $styles;
	}

	protected function numberFormat(int $decimals): string {
		return $decimals > 0 ? '#,##0.' . str_repeat('0', $decimals) : '#,##0';
	}

	/**
	 * Decimal places of a money column: `decimals`, else the currency's (Money module), else 2
	 *
	 */
	protected function moneyScale(array $column): int {
		if (isset($column['decimals'])) return (int) $column['decimals'];
		$modules = $this->wire()->modules;
		if ($modules->isInstalled('Money')) {
			try {
				return $modules->get('Money')->scale(($column['currency'] ?? '') ?: null);
			} catch (WireException $e) {
				// unknown currency code: fall through
			}
		}
		return 2;
	}

	/**
	 * Cell text for CSV: numbers with the decimal point setting, dates ISO, text guarded against formulas
	 *
	 */
	protected function csvString(mixed $value, array $column, array $options): string {
		if ($value === null) return '';
		if ($value instanceof \DateTimeInterface) {
			$time = $value->format('H:i:s') !== '00:00:00' || $column['type'] === 'datetime';
			return $value->format($column['type'] === 'date' || !$time ? 'Y-m-d' : 'Y-m-d H:i:s');
		}
		if (is_int($value)) return (string) $value;
		if (is_float($value)) {
			$decimals = $column['type'] === 'money' ? $this->moneyScale($column) : (isset($column['decimals']) ? (int) $column['decimals'] : null);
			$text = $decimals !== null ? number_format($value, $decimals, '.', '') : $this->floatString($value);
			return $options['csvDecimalPoint'] === ',' ? str_replace('.', ',', $text) : $text;
		}
		return $this->csvSafe((string) $value);
	}

	/**
	 * Text that a spreadsheet would run as a formula (= + - @ tab CR) gets a leading apostrophe
	 *
	 */
	protected function csvSafe(string $text): string {
		if ($text === '' || is_numeric($text)) return $text;
		return in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $text : $text;
	}

	protected function displayWidth(mixed $value, array $column): int {
		if ($value === null) return 0;
		if ($value instanceof \DateTimeInterface) return $column['type'] === 'date' ? 10 : 16;
		if (is_int($value) || is_float($value)) return strlen((string) $value) + 3;
		$width = 0;
		foreach (explode("\n", (string) $value) as $text) $width = max($width, mb_strlen($text));
		return $width;
	}

	/**
	 * Timestamp, 'Y-m-d…' string or DateTime as DateTimeImmutable; null when not a date
	 *
	 */
	protected function date(mixed $value): ?\DateTimeImmutable {
		if ($value instanceof \DateTimeInterface) return \DateTimeImmutable::createFromInterface($value);
		if (is_int($value) || (is_string($value) && ctype_digit($value))) {
			return (new \DateTimeImmutable('@' . $value))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
		}
		if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $value)) {
			try {
				return new \DateTimeImmutable($value);
			} catch (\Exception $e) {
				return null;
			}
		}
		return null;
	}

	protected function yesNo(bool $value): string {
		return $value ? $this->_('Yes') : $this->_('No');
	}

	protected function floatString(float $value): string {
		$text = (string) $value; // shortest exact form in PHP 8 ("12.9", not "12.900000000000000355")
		if (stripos($text, 'E') !== false) $text = rtrim(rtrim(number_format($value, 14, '.', ''), '0'), '.');
		return $text;
	}

	protected function sheetName(string $name): string {
		$name = trim(str_replace(['\\', '/', '?', '*', ':', '[', ']'], ' ', $name), " '");
		return mb_substr($name !== '' ? $name : 'Sheet1', 0, 31);
	}

	// ─── Reading helpers ──────────────────────────────────────────────────

	/**
	 * @return XlsxReader|CsvReader|OdsReader
	 *
	 */
	protected function reader(string $file, string $format, array $options): XlsxReader|CsvReader|OdsReader {
		if (!in_array($format, self::formats, true)) {
			throw new WireException("Spreadsheet: cannot read '$format' (" . implode(', ', self::formats) . ')');
		}
		if (!is_file($file) || !is_readable($file)) throw new WireException('Spreadsheet: file is missing or not readable');
		if ($format === 'csv') {
			$csvOptions = new CsvReaderOptions();
			$csvOptions->SHOULD_PRESERVE_EMPTY_ROWS = true; // keeps line numbers right; read() skips empty rows
			$csvOptions->FIELD_DELIMITER = isset($options['csvDelimiterRead'])
				? $this->delimiter($options['csvDelimiterRead'])
				: $this->detectDelimiter($file);
			$encoding = $this->csvFileEncoding($file, (string) $options['csvEncoding']);
			if ($encoding !== 'UTF-8') $csvOptions->ENCODING = $encoding;
			$reader = new CsvReader($csvOptions);
		} elseif ($format === 'ods') {
			$odsOptions = new \OpenSpout\Reader\ODS\Options();
			$odsOptions->SHOULD_PRESERVE_EMPTY_ROWS = true;
			$reader = new OdsReader($odsOptions);
		} else {
			$xlsxOptions = new \OpenSpout\Reader\XLSX\Options();
			$xlsxOptions->SHOULD_PRESERVE_EMPTY_ROWS = true;
			$reader = new XlsxReader($xlsxOptions);
		}
		try {
			$reader->open($file);
		} catch (OpenSpoutException $e) {
			throw new WireException($this->_('The file could not be read. Check that it is a valid XLSX, CSV or ODS file.'));
		}
		return $reader;
	}

	protected function sheet(XlsxReader|CsvReader|OdsReader $reader, int|string $which): \OpenSpout\Reader\SheetInterface {
		foreach ($reader->getSheetIterator() as $sheet) {
			if (is_int($which) ? $sheet->getIndex() === $which : $sheet->getName() === $which) return $sheet;
		}
		throw new WireException(sprintf($this->_('Sheet "%s" not found'), (string) $which));
	}

	/**
	 * Cell value as read: trimmed string, int, decimal string, bool, date string, or null
	 *
	 */
	protected function readValue(mixed $value): mixed {
		if ($value === null) return null;
		if (is_string($value)) {
			$value = trim(str_replace("\u{00A0}", ' ', $value));
			return $value === '' ? null : $value;
		}
		if (is_float($value)) {
			if (floor($value) === $value && abs($value) < PHP_INT_MAX) return (int) $value;
			return $this->floatString($value);
		}
		if ($value instanceof \DateTimeInterface) {
			return $value->format('H:i:s') === '00:00:00' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:s');
		}
		if ($value instanceof \DateInterval) return $value->format('%H:%I:%S');
		return $value; // int, bool
	}

	protected function headerKey(string $header): string {
		return mb_strtolower(preg_replace('/\s+/u', ' ', trim(str_replace("\u{00A0}", ' ', $header))));
	}

	/**
	 * Delimiter of a CSV file: the most frequent of ; , tab | in its first line
	 *
	 */
	protected function detectDelimiter(string $file): string {
		$handle = fopen($file, 'r');
		$line = $handle ? (string) fgets($handle, 65536) : '';
		if ($handle) fclose($handle);
		$line = preg_replace('/"[^"]*"/', '', $line); // ignore delimiters inside quotes
		$best = ',';
		$most = 0;
		foreach ([',', ';', "\t", '|'] as $delimiter) {
			$count = substr_count($line, $delimiter);
			if ($count > $most) [$best, $most] = [$delimiter, $count];
		}
		return $best;
	}

	/**
	 * UTF-8 when the start of the file is valid UTF-8, otherwise the fallback setting
	 *
	 */
	protected function csvFileEncoding(string $file, string $fallback): string {
		$sample = (string) file_get_contents($file, false, null, 0, 262144);
		if (str_starts_with($sample, "\xEF\xBB\xBF")) return 'UTF-8';
		// a multibyte character may be cut at the end of the sample
		if (mb_check_encoding($sample, 'UTF-8') || mb_check_encoding(substr($sample, 0, -3), 'UTF-8') && strlen($sample) === 262144) return 'UTF-8';
		return $fallback !== '' ? $fallback : 'Windows-1252';
	}

	protected function missingColumns(string $file, array $options, array $rules): array {
		$required = $options['required'] ?? null;
		if ($required === null) {
			$required = [];
			foreach ($rules as $key => $rule) {
				if (str_contains((string) $key, '.')) continue;
				$list = is_string($rule) ? explode('|', $rule) : (array) $rule;
				if (in_array('required', $list, true)) $required[] = (string) $key;
			}
			if (is_callable($options['prepare'] ?? null)) $required = []; // prepare may build them
		}
		if (!$required) return [];
		$present = [];
		$map = [];
		foreach ((array) ($options['columns'] ?? []) as $header => $key) $map[$this->headerKey((string) $header)] = (string) $key;
		foreach ($this->headers($file, $options) as $header) {
			$present[$this->headerKey($header)] = true;
			$present[$this->headerKey($map[$this->headerKey($header)] ?? $header)] = true;
		}
		$missing = [];
		foreach ($required as $name) {
			if (isset($present[$this->headerKey((string) $name)])) continue;
			$header = array_search($name, (array) ($options['columns'] ?? []), true);
			$missing[] = $header !== false ? (string) $header : (string) $name;
		}
		return $missing;
	}

	protected function prepareRow(callable $prepare, array $row, int $line): array {
		$row = $prepare($row, $line);
		if (!is_array($row)) throw new WireException("Spreadsheet: 'prepare' must return an array");
		return $row;
	}

	// ─── Options ──────────────────────────────────────────────────────────

	/**
	 * Options merged over the module settings
	 *
	 */
	protected function options(array $options): array {
		if (!empty($options['_merged'])) return $options; // import() passes merged options to read()
		$options['_merged'] = true;
		// a csvDelimiter given by the caller is used for reading too, instead of detection
		if (isset($options['csvDelimiter'])) $options['csvDelimiterRead'] = $options['csvDelimiter'];
		foreach ((new SpreadsheetConfig())->getDefaults() as $key => $default) {
			if (!array_key_exists($key, $options)) $options[$key] = $this->get($key) ?? $default;
		}
		return $options;
	}

	protected function delimiter(mixed $delimiter): string {
		$delimiter = (string) $delimiter;
		if ($delimiter === 'tab' || $delimiter === '\t') $delimiter = "\t";
		if (!in_array($delimiter, [',', ';', "\t", '|'], true)) throw new WireException("Spreadsheet: invalid CSV delimiter");
		return $delimiter;
	}

	/**
	 * Load OpenSpout from this module's vendor folder
	 *
	 * @throws WireException When vendor/ is missing
	 *
	 */
	protected function loadVendor(): void {
		if (class_exists(XlsxWriter::class)) return;
		$autoload = __DIR__ . '/vendor/autoload.php';
		if (!is_file($autoload)) throw new WireException('Spreadsheet: OpenSpout is missing from site/modules/Spreadsheet/vendor/.');
		require_once $autoload;
	}
}
