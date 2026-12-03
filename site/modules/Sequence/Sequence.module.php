<?php

namespace ProcessWire;

/**
 * Sequence
 *
 * Document numbers for invoices, offers, orders, reclamations… (2026-00042): one counter per
 * series name and period (year or month, from the pattern), taken atomically so two users
 * saving at the same moment never get the same number. issue() takes the number in the same
 * transaction as the document save, so a failed save gives the number back: no gaps.
 * Utility module: one table of its own, no fields, templates or endpoints.
 *
 *   Sequence.module.php   module class (this file), creates the `sequence` table on install
 *   Sequence.config.php   settings: default pattern, pattern per series, counters (read-only)
 *
 * Usage
 * ─────────────────────────────────────────────────────────────────────
 *   $sequence = $modules->get('Sequence');
 *
 *   // Gapless (invoices): number and save succeed together or not at all
 *   $number = $sequence->issue('invoice', function (string $number) use ($invoice) {
 *       $invoice->of(false);
 *       $invoice->invoices_number = $number;
 *       $invoice->save();
 *   }, ['date' => $invoice->invoices_date]);
 *
 *   $sequence->next('offer');                        // "2026-00007" (may leave gaps)
 *   $sequence->peek('invoice');                      // next number, without taking it
 *   $sequence->setCurrent('invoice', 41);            // continue from an old system: next is 42
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property string $pattern Default pattern, e.g. '{Y}-{n:5}'
 * @property string $series Pattern per series, one "name = pattern" per line
 *
 */
class Sequence extends WireData implements Module, ConfigurableModule {

	/** Table holding one row per series and period */
	const table = 'sequence';

	/** Series names: letters, digits, dot, dash, underscore */
	const nameRegex = '/^[a-z0-9][a-z0-9._-]{0,63}$/i';

	public static function getModuleInfo(): array {
		return [
			'title' => 'Sequence',
			'version' => 100,
			'summary' => 'Document numbers per series and year (2026-00042), atomic and gapless',
			'author' => 'Ivan Milincic',
			'icon' => 'sort-numeric-asc',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2'],
		];
	}

	// ─── Numbers ──────────────────────────────────────────────────────────

	/**
	 * Take a number and run $save in the same transaction
	 *
	 * The counter row stays locked until $save returns, so numbers are given in the order the
	 * documents are saved. If $save throws, the transaction is rolled back, the number is
	 * returned to the series and the exception is rethrown. Use this for invoices and every
	 * other series that must have no gaps.
	 *
	 * Called inside a transaction the caller started, it joins it: the caller commits or
	 * rolls back.
	 *
	 * @param string $name Series name, e.g. 'invoice', 'invoice.shop2'
	 * @param callable $save fn(string $number, int $value): mixed, saves the document with its number
	 * @param array $options `date` (document date: int|string|\DateTimeInterface, default now), `pattern` (default pattern for this series)
	 * @return string The formatted number
	 * @throws WireException Invalid series, pattern or date, or no transaction support
	 * @throws \Throwable Whatever $save throws
	 *
	 */
	public function issue(string $name, callable $save, array $options = []): string {
		$name = $this->name($name);
		$pattern = $this->patternOf($name, $options);
		$time = $this->timestamp($options['date'] ?? null);
		$period = $this->period($pattern, $time);
		$database = $this->wire()->database;
		$own = !$database->inTransaction();

		// Our own transaction: create the row first (autocommit) and retry on a deadlock,
		// which is safe because nothing has been saved yet
		if ($own) $this->ensureRow($name, $period);
		for ($attempt = 1; ; $attempt++) {
			if ($own) $this->beginTransaction();
			try {
				$value = $this->increment($name, $period, $pattern);
				break;
			} catch (\Throwable $e) {
				if ($own && $database->inTransaction()) $database->rollBack();
				if ($own && $attempt < 3 && $this->isDeadlock($e)) continue;
				throw $e;
			}
		}

		$number = $this->format($pattern, $value, $time);
		try {
			$save($number, $value);
			if ($own) $database->commit();
		} catch (\Throwable $e) {
			if ($own && $database->inTransaction()) $database->rollBack();
			throw $e;
		}
		return $number;
	}

	/**
	 * Take the next number of a series
	 *
	 * Atomic: two requests never get the same number. If the document is not saved afterwards,
	 * the number is lost (a gap). Fine for offers and orders; use issue() for invoices.
	 * Inside a caller's transaction it joins it, like issue().
	 *
	 * @param string $name Series name
	 * @param array $options `date`, `pattern` (see issue())
	 * @return string
	 * @throws WireException
	 *
	 */
	public function next(string $name, array $options = []): string {
		return $this->issue($name, fn() => null, $options);
	}

	/**
	 * The number next() would give now, without taking it
	 *
	 * For previews ("will be 2026-00042"). Another user can take it first: never save it.
	 *
	 * @param string $name Series name
	 * @param array $options `date`, `pattern`
	 * @return string
	 * @throws WireException
	 *
	 */
	public function peek(string $name, array $options = []): string {
		$pattern = $this->patternOf($name, $options);
		$date = $this->timestamp($options['date'] ?? null);
		return $this->format($pattern, $this->current($name, $options) + 1, $date);
	}

	/**
	 * Last value taken in a series for the period of the date (0 when none yet)
	 *
	 * @param string $name Series name
	 * @param array $options `date`, `pattern`
	 * @return int
	 * @throws WireException
	 *
	 */
	public function current(string $name, array $options = []): int {
		$name = $this->name($name);
		$period = $this->period($this->patternOf($name, $options), $this->timestamp($options['date'] ?? null));
		$query = $this->wire()->database->prepare('SELECT value FROM ' . self::table . ' WHERE name=:name AND period=:period');
		$query->bindValue(':name', $name);
		$query->bindValue(':period', $period);
		$query->execute();
		$value = $query->fetchColumn();
		$query->closeCursor();
		return $value === false ? 0 : (int) $value;
	}

	/**
	 * Set the last value taken, so the next number is $value + 1
	 *
	 * For continuing numbering from another system (setCurrent('invoice', 41) → next is 42). Lowering
	 * a counter would give out numbers that already exist, so it throws unless `force` is set.
	 * Only call it from code that superusers (or a dedicated permission) control.
	 *
	 * @param string $name Series name
	 * @param int $value Last value used, 0 to start at 1
	 * @param array $options `date`, `pattern`, `force` (bool: allow lowering)
	 * @return void
	 * @throws WireException
	 *
	 */
	public function setCurrent(string $name, int $value, array $options = []): void {
		if ($value < 0) throw new WireException('Sequence: value must be 0 or more');
		$name = $this->name($name);
		$period = $this->period($this->patternOf($name, $options), $this->timestamp($options['date'] ?? null));
		$database = $this->wire()->database;
		$own = !$database->inTransaction();
		$this->ensureRow($name, $period);
		if ($own) $this->beginTransaction();
		try {
			$current = $this->lockedValue($name, $period, true);
			if ($value < $current && empty($options['force'])) {
				throw new WireException("Sequence: '$name' is at $current; setCurrent($value) would repeat numbers (use 'force')");
			}
			$query = $database->prepare('UPDATE ' . self::table . ' SET value=:value WHERE name=:name AND period=:period');
			$query->bindValue(':value', $value, \PDO::PARAM_INT);
			$query->bindValue(':name', $name);
			$query->bindValue(':period', $period);
			$query->execute();
			if ($own) $database->commit();
		} catch (\Throwable $e) {
			if ($own && $database->inTransaction()) $database->rollBack();
			throw $e;
		}
		$this->wire()->log->save('sequence', "set $name/" . ($period === '' ? '-' : $period) . " to $value");
	}

	/**
	 * All counters: list of ['name', 'period', 'value', 'pattern' (last used)]
	 *
	 * @param string $name Only this series (optional)
	 * @return array<int, array{name: string, period: string, value: int, pattern: string}>
	 *
	 */
	public function counters(string $name = ''): array {
		$sql = 'SELECT name, period, value, pattern FROM ' . self::table;
		if ($name !== '') $sql .= ' WHERE name=:name';
		$query = $this->wire()->database->prepare($sql . ' ORDER BY name, period');
		if ($name !== '') $query->bindValue(':name', $this->name($name));
		$query->execute();
		$rows = [];
		while ($row = $query->fetch(\PDO::FETCH_ASSOC)) {
			$rows[] = ['name' => (string) $row['name'], 'period' => (string) $row['period'], 'value' => (int) $row['value'], 'pattern' => (string) $row['pattern']];
		}
		$query->closeCursor();
		return $rows;
	}

	// ─── Patterns ─────────────────────────────────────────────────────────

	/**
	 * Format a value with a pattern
	 *
	 * Tokens: {n} the number, {n:5} padded with zeros to 5 digits, {Y} 2026, {y} 26, {m} 03.
	 * Everything else is literal text, so a prefix is just part of the pattern: 'INV-{Y}-{n:5}'.
	 *
	 * @param string $pattern
	 * @param int $value
	 * @param int|string|\DateTimeInterface|null $date Default now
	 * @return string
	 * @throws WireException Invalid pattern
	 *
	 */
	public function format(string $pattern, int $value, int|string|\DateTimeInterface|null $date = null): string {
		$this->validatePattern($pattern);
		$time = $this->timestamp($date);
		return preg_replace_callback('/\{(n(?::(\d{1,2}))?|Y|y|m)\}/', function ($m) use ($value, $time) {
			return match ($m[1][0]) {
				'n' => isset($m[2]) ? str_pad((string) $value, (int) $m[2], '0', STR_PAD_LEFT) : (string) $value,
				'Y' => date('Y', $time),
				'y' => date('y', $time),
				'm' => date('m', $time),
			};
		}, $pattern);
	}

	/**
	 * Pattern used for a series
	 *
	 * Its line in the settings, else $options['pattern'], else the pattern it was last numbered
	 * with (so previews and the settings show the real format), else the default pattern.
	 *
	 * @param string $name
	 * @param array $options `pattern` (the calling module's default for this series)
	 * @return string
	 * @throws WireException Invalid pattern
	 *
	 */
	public function patternOf(string $name, array $options = []): string {
		$name = $this->name($name);
		$pattern = $this->seriesPatterns()[$name] ?? ($options['pattern'] ?? null) ?? $this->lastPattern($name) ?? ($this->pattern ?: '{Y}-{n:5}');
		$this->validatePattern($pattern);
		return $pattern;
	}

	/**
	 * Period a pattern resets by: '2026-03' with {m}, '2026' with {Y} or {y}, '' (never) otherwise
	 *
	 * @param string $pattern
	 * @param int $time
	 * @return string
	 *
	 */
	public function period(string $pattern, int $time): string {
		if (str_contains($pattern, '{m}')) return date('Y-m', $time);
		if (str_contains($pattern, '{Y}') || str_contains($pattern, '{y}')) return date('Y', $time);
		return '';
	}

	/**
	 * Patterns from the "series" setting: name => pattern
	 *
	 * @return array<string, string>
	 *
	 */
	public function seriesPatterns(): array {
		$patterns = [];
		foreach (preg_split('/\R/', (string) $this->series) as $line) {
			$line = trim($line);
			if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
			[$name, $pattern] = array_map('trim', explode('=', $line, 2));
			if ($name !== '' && $pattern !== '') $patterns[$name] = $pattern;
		}
		return $patterns;
	}

	/**
	 * Throw if a pattern has no {n} or an unknown {token}
	 *
	 * @param string $pattern
	 * @throws WireException
	 *
	 */
	public function validatePattern(string $pattern): void {
		if (!preg_match('/\{n(?::\d{1,2})?\}/', $pattern)) {
			throw new WireException("Sequence: pattern '$pattern' needs {n} or {n:digits}");
		}
		$rest = preg_replace('/\{(n(?::\d{1,2})?|Y|y|m)\}/', '', $pattern);
		if (preg_match('/[{}]/', $rest)) {
			throw new WireException("Sequence: pattern '$pattern' has an unknown token (use {n}, {n:5}, {Y}, {y}, {m})");
		}
	}

	// ─── Internals ────────────────────────────────────────────────────────

	/**
	 * Increment the counter inside the current transaction and return the new value
	 *
	 * The UPDATE locks the row until the transaction ends, so concurrent callers wait. The row
	 * is normally created before the transaction (ensureRow()); inside a caller's transaction
	 * it may still be missing, then it is created here.
	 *
	 */
	protected function increment(string $name, string $period, string $pattern): int {
		$query = $this->wire()->database->prepare('UPDATE ' . self::table . ' SET value=value+1, pattern=:pattern WHERE name=:name AND period=:period');
		$query->bindValue(':pattern', $pattern);
		$query->bindValue(':name', $name);
		$query->bindValue(':period', $period);
		$query->execute();
		if (!$query->rowCount()) {
			$this->ensureRow($name, $period);
			$query->execute();
		}
		return $this->lockedValue($name, $period);
	}

	/**
	 * Pattern the series was last numbered with, or null
	 *
	 */
	protected function lastPattern(string $name): ?string {
		$query = $this->wire()->database->prepare('SELECT pattern FROM ' . self::table . " WHERE name=:name AND pattern!='' ORDER BY period DESC LIMIT 1");
		$query->bindValue(':name', $name);
		$query->execute();
		$pattern = $query->fetchColumn();
		$query->closeCursor();
		return $pattern === false ? null : (string) $pattern;
	}

	/**
	 * Create the counter row at 0 if it doesn't exist
	 *
	 * Called outside the transaction where possible: INSERT IGNORE on an existing row takes a
	 * shared lock, and a later UPDATE in the same transaction would then deadlock with others.
	 *
	 */
	protected function ensureRow(string $name, string $period): void {
		$query = $this->wire()->database->prepare('INSERT IGNORE INTO ' . self::table . ' (name, period, value) VALUES (:name, :period, 0)');
		$query->bindValue(':name', $name);
		$query->bindValue(':period', $period);
		$query->execute();
	}

	/**
	 * Value of a row in the current transaction (after an UPDATE it is this transaction's own)
	 *
	 * @param bool $lock Lock the row first (UPDATE without a change), for read-then-write
	 *
	 */
	protected function lockedValue(string $name, string $period, bool $lock = false): int {
		$database = $this->wire()->database;
		if ($lock) {
			$query = $database->prepare('UPDATE ' . self::table . ' SET value=value WHERE name=:name AND period=:period');
			$query->bindValue(':name', $name);
			$query->bindValue(':period', $period);
			$query->execute();
		}
		$query = $database->prepare('SELECT value FROM ' . self::table . ' WHERE name=:name AND period=:period');
		$query->bindValue(':name', $name);
		$query->bindValue(':period', $period);
		$query->execute();
		$value = (int) $query->fetchColumn();
		$query->closeCursor();
		return $value;
	}

	/**
	 * Is this a deadlock or serialization failure the database asks to retry?
	 *
	 */
	protected function isDeadlock(\Throwable $e): bool {
		$info = $e instanceof \PDOException ? ($e->errorInfo ?? []) : [];
		return (string) $e->getCode() === '40001' || ($info[0] ?? '') === '40001' || (int) ($info[1] ?? 0) === 1213
			|| stripos($e->getMessage(), 'deadlock') !== false;
	}

	protected function beginTransaction(): void {
		$database = $this->wire()->database;
		if (!$database->supportsTransaction(self::table)) {
			throw new WireException('Sequence: the database engine does not support transactions (InnoDB is required)');
		}
		$database->beginTransaction();
	}

	protected function name(string $name): string {
		if (!preg_match(self::nameRegex, $name)) {
			throw new WireException("Sequence: invalid series name '$name' (letters, digits, . _ -, up to 64)");
		}
		return strtolower($name);
	}

	protected function timestamp(int|string|\DateTimeInterface|null $date): int {
		if ($date === null || $date === '' || $date === 0) return time();
		if ($date instanceof \DateTimeInterface) return $date->getTimestamp();
		if (is_int($date) || ctype_digit($date)) return (int) $date;
		$time = strtotime($date);
		if ($time === false) throw new WireException("Sequence: invalid date '$date'");
		return $time;
	}

	// ─── Install ──────────────────────────────────────────────────────────

	public function ___install(): void {
		$database = $this->wire()->database;
		$engine = $this->wire()->config->dbEngine;
		$charset = $this->wire()->config->dbCharset;
		$database->exec('CREATE TABLE IF NOT EXISTS ' . self::table . ' (' .
			'name VARCHAR(64) NOT NULL, ' .
			"period VARCHAR(7) NOT NULL DEFAULT '', " .
			'value INT UNSIGNED NOT NULL DEFAULT 0, ' .
			"pattern VARCHAR(64) NOT NULL DEFAULT '', " .
			'PRIMARY KEY (name, period)' .
			") ENGINE=$engine DEFAULT CHARSET=$charset");
	}

	/**
	 * The table is kept on uninstall: it holds issued numbers, and dropping it would restart
	 * every series at 1. Drop it by hand when it is really no longer needed.
	 *
	 */
	public function ___uninstall(): void {
		$this->warning($this->_('Sequence: the "sequence" table was kept. Drop it by hand if its counters are no longer needed.'));
	}
}
