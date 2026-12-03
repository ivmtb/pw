# Sequence

The Sequence module gives out document numbers per series and period, atomically. It is not
autoloaded; get it when you need it:

```php
$sequence = $modules->get('Sequence'); // or wire()->modules->get('Sequence')
```

Conventions: `AGENTS.md`.

---

## Arguments

- `$name`: series name, letters, digits, `.`, `_`, `-`, up to 64 characters, case-insensitive
  (stored lowercase). Created on first use. Invalid names throw `WireException`.
- `$options['date']`: document date as a timestamp, date string or `DateTimeInterface`;
  picks the period (year or month). Default: now. An unparseable string throws.
- `$options['pattern']`: the calling feature's default pattern for this series. The series'
  line in the module settings wins over it. Without either: the pattern the series was last
  numbered with (stored with the counter), else the default pattern setting.

## Patterns

| Token | Output |
|---|---|
| `{n}` | the number: `42` |
| `{n:5}` | padded with zeros to 5 digits: `00042` (longer numbers are not cut) |
| `{Y}` | year, 4 digits: `2026` |
| `{y}` | year, 2 digits: `26` |
| `{m}` | month, 2 digits: `03` |

Other text is literal. A pattern must contain `{n}` or `{n:digits}`; unknown `{tokens}` throw.
The period follows the tokens: `{m}` → monthly (`2026-03`), else `{Y}`/`{y}` → yearly
(`2026`), else never resets (`''`).

---

## Methods

| Method | Returns | Description |
|---|---|---|
| `issue(string $name, callable $save, array $options = [])` | `string` | Takes the next number and calls `$save(string $number, int $value)` in the same transaction. If `$save` throws, the number is rolled back and the exception rethrown. Inside a caller's transaction it joins it (no commit/rollback of its own). Retries up to 3 times on a deadlock before `$save` runs |
| `next(string $name, array $options = [])` | `string` | Takes the next number (atomic). Not saved afterwards → a gap |
| `peek(string $name, array $options = [])` | `string` | The number `next()` would give now, not taken. For previews only |
| `current(string $name, array $options = [])` | `int` | Last value taken in the period (0 if none) |
| `setCurrent(string $name, int $value, array $options = [])` | `void` | Sets the last value taken (next is `$value + 1`). Throws when lowering unless `$options['force']`. Logged to the `sequence` log |
| `counters(string $name = '')` | `array` | `[['name', 'period', 'value', 'pattern'], …]`, all series or one; `pattern` is the last one used |
| `format(string $pattern, int $value, $date = null)` | `string` | Formats a value: `format('{Y}-{n:5}', 42, '2026-06-01')` → `"2026-00042"` |
| `patternOf(string $name, array $options = [])` | `string` | Pattern used for a series (settings → option → last used → default) |
| `period(string $pattern, int $time)` | `string` | `'2026'`, `'2026-03'` or `''` |
| `seriesPatterns()` | `array` | `name => pattern` from the settings |
| `validatePattern(string $pattern)` | `void` | Throws `WireException` when invalid |

---

## Settings

| Property | Default | Description |
|---|---|---|
| `pattern` | `{Y}-{n:5}` | Default pattern |
| `series` | `''` | One `name = pattern` per line; `#` starts a comment |

## Errors

All throw `WireException` with a `Sequence:` prefix: invalid series name, pattern or date,
negative or lowering `setCurrent()` without `force`, database without transaction support.
`issue()` rethrows whatever `$save` throws.
