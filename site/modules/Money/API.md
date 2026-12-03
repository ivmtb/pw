# Money

The Money module does exact money arithmetic (amounts, VAT, document totals, allocation,
formatting) with [brick/money](https://github.com/brick/money). It is not autoloaded; get it
when you need it:

```php
$money = $modules->get('Money'); // or wire()->modules->get('Money')
```

Conventions: `AGENTS.md`.

---

## Amounts in, decimal strings out

Every `$amount` argument accepts a decimal string with a dot (`"1234.50"`, `"-3"`), an int,
a float (converted at 14 decimals, so `0.1 + 0.2` is `"0.3"`), a `Brick\Math\BigNumber` or a
`Brick\Money\Money`. `null` and `''` are 0. Anything else, including localized strings
(`"1,5"`), throws `WireException`.

Methods return decimal strings rounded to the currency's minor unit (`"20.00"` for EUR,
`"1500"` for JPY, `"1.000"` for KWD) with the configured rounding mode. That is the format of
FieldtypeDecimal values and JsonApi output.

`$currency` is an ISO 4217 code, case-insensitive; `null` (or omitted) uses the default
currency setting. An unknown code throws `WireException`.

---

## Methods

### Amounts

| Method | Returns | Description |
|---|---|---|
| `decimal($amount, ?string $currency = null)` | `string` | Amount rounded to the minor unit: `decimal('19.999')` → `"20.00"` |
| `sum(iterable $amounts, ?string $currency = null)` | `string` | Sum, each amount rounded first |
| `multiply($amount, $factor, ?string $currency = null)` | `string` | Amount × factor, rounded once: `multiply('0.335', 3)` → `"1.01"` |
| `percent($amount, $percent, ?string $currency = null)` | `string` | Percentage of an amount: `percent('250', '7.5')` → `"18.75"` |
| `compare($a, $b)` | `int` | -1, 0 or 1; `compare('1.10', '1.1')` → 0 |
| `split($amount, int $parts, ?string $currency = null)` | `string[]` | Equal parts that add up exactly; leftover minor units go to the first: `split('100', 3)` → `["33.34", "33.33", "33.33"]` |
| `allocate($amount, array $ratios, ?string $currency = null)` | `string[]` | Parts by integer ratios, adding up exactly; keys of `$ratios` kept: `allocate('100', ['a' => 70, 'b' => 30])` |
| `of($amount, ?string $currency = null)` | `Brick\Money\Money` | Library object rounded to the minor unit, for its full API. A `Money` in another currency than `$currency` throws (no conversion) |
| `number($amount)` | `Brick\Math\BigDecimal` | Exact decimal, not rounded, for your own brick/math arithmetic |

### VAT

`$rate` is a percent: `20`, `"8.5"`. Amounts are rounded before the VAT is computed.

| Method | Returns | Description |
|---|---|---|
| `tax($net, $rate, ?string $currency = null)` | `string` | VAT on a net amount: `tax('100', 20)` → `"20.00"` |
| `gross($net, $rate, ?string $currency = null)` | `string` | Net + VAT: `gross('100', 20)` → `"120.00"` |
| `taxIncluded($gross, $rate, ?string $currency = null)` | `string` | VAT contained in a price that includes it: gross × rate / (100 + rate) |
| `net($gross, $rate, ?string $currency = null)` | `string` | Gross − `taxIncluded()`: `net('120', 20)` → `"100.00"` |
| `totals(array $items, array $options = [])` | `array` | Totals of document line items, see below |

### Formatting and settings

| Method | Returns | Description |
|---|---|---|
| `format($amount, ?string $currency = null, array $options = [])` | `string` | `"1.234,50 EUR"`: rounded, with the formatting settings. `$options` overrides them per call: `decimalPoint`, `thousandsSep`, `currencyDisplay` (`code`, `symbol`, `none`), `currencyPosition` (`after`, `before`), `decimals` (int) |
| `symbol(?string $currency = null)` | `string` | `"€"`, `"$"`, `"£"`; the code when there is no common symbol (`"RSD"`). Needs `intl`, otherwise the code |
| `currencyOf(?string $currency = null)` | `string` | Validated uppercase code, or the default currency |
| `scale(?string $currency = null)` | `int` | Decimal places of the currency: 2, 0 (JPY), 3 (KWD) |
| `roundingMode()` | `Brick\Math\RoundingMode` | `HALF_UP` or `HALF_EVEN`, from the settings |

---

## totals()

```php
$totals = $money->totals([
	['quantity' => 2, 'price' => '45.00', 'taxRate' => 20],
	['quantity' => '1.5', 'price' => '10', 'discount' => 10, 'taxRate' => 10],
	['price' => '15.00'],                                   // quantity 1, no VAT
], ['currency' => 'EUR']);
```

Items (any keys, kept in `lines`):

| Key | Default | Description |
|---|---|---|
| `quantity` | `1` | May be decimal or negative (credit notes) |
| `price` | `0` | Unit price; net unless `pricesIncludeTax` |
| `discount` | `0` | Percent off the line |
| `taxRate` | `0` | VAT percent; `"20.00"`, `20` and `20.0` are the same rate |

Options:

| Option | Default | Description |
|---|---|---|
| `currency` | setting | ISO code; sets the decimal places |
| `taxRounding` | setting (`document`) | `document`: VAT per rate = rate × summed base of that rate, rounded once (EN 16931, SEF, Peppol). `line`: VAT rounded per line and summed |
| `pricesIncludeTax` | `false` | Prices include VAT (retail): line amounts are gross, VAT is extracted, `total` is the sum of the gross amounts |

Each line amount is quantity × price − discount, rounded to the minor unit. In `document`
mode the line `tax` values are informative and may not add up to the document `tax`.

Result (all amounts decimal strings):

```php
[
	'lines'    => [0 => ['net' => '90.00', 'tax' => '18.00', 'total' => '108.00'], 1 => […], 2 => […]],
	'net'      => '118.50',
	'rates'    => [                                   // lowest rate first; a list in JSON
		['rate' => '0',  'base' => '15.00', 'tax' => '0.00'],
		['rate' => '10', 'base' => '13.50', 'tax' => '1.35'],
		['rate' => '20', 'base' => '90.00', 'tax' => '18.00'],
	],
	'taxes'    => [0 => '0.00', 10 => '1.35', 20 => '18.00'],   // rate => VAT, for templates
	'tax'      => '19.35',
	'total'    => '137.85',
	'currency' => 'EUR',
]
```

The Pdf module's `totals($items, $currency, $options)` returns this result.

---

## Settings

Modules → Configure → Money. Read as properties (`$money->currency`).

| Property | Default | Description |
|---|---|---|
| `currency` | `EUR` | Default ISO 4217 code |
| `rounding` | `halfUp` | `halfUp` (0.125 → 0.13) or `halfEven` (0.125 → 0.12) |
| `taxRounding` | `document` | `document` or `line`, see `totals()` |
| `decimalPoint` | `,` | `format()` |
| `thousandsSep` | `.` | `format()`; `.`, `,`, space, non-breaking space, `'` or none |
| `currencyDisplay` | `code` | `code`, `symbol` or `none` |
| `currencyPosition` | `after` | `after` or `before` |

## Errors

`WireException` with a message starting `Money:` for an invalid amount, unknown currency,
negative tax rate, invalid `taxRounding`, a non-array line item, `split()` with fewer than 1
part, or invalid `allocate()` ratios.
