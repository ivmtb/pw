# Money

Utility module: exact money arithmetic for business modules (amounts, VAT, document totals,
allocation, formatting), using [brick/money](https://github.com/brick/money). It has no
schema, endpoints, abilities or hooks of its own, and does not follow the Blueprint structure.

Full PHP API: [API.md](API.md). Workflows (storing amounts, invoice totals, VAT-inclusive
prices, installments, formatting, testing, updating the library): the `processwire-money`
skill (`.agents/skills/processwire-money/`).

## Structure

```
site/modules/Money/
├── Money.module.php   of(), decimal(), sum(), multiply(), percent(), compare(), split(), allocate(),
│                      tax(), gross(), net(), taxIncluded(), totals(), format(), symbol(),
│                      currencyOf(), scale(), number(), roundingMode()
├── Money.config.php   settings: default currency, rounding, VAT rounding, formatting (+ preview)
├── composer.json      brick/money (+ brick/math pinned to 0.13), only for updating vendor/
└── vendor/            brick/money + brick/math, committed to git
```

## Usage

```php
$money = $modules->get('Money');

$line  = $money->multiply($item->price, $item->qty);          // "38.70"
$totals = $money->totals($items);                             // net, rates, taxes, tax, total
$order->total = $totals['total'];                             // FieldtypeDecimal takes the string
$money->split($order->total, 3);                              // installments that add up exactly
$money->format($order->total, $order->currency);              // "1.234,50 EUR" for PDFs and emails
```

## Rules

- **Amounts are decimal strings, never floats.** Every method takes `"1234.50"`, an int, a
  float (converted at 14 decimals), a brick `BigNumber` or `Money`, and returns decimal
  strings rounded to the currency's minor unit. `null` and `''` count as 0. Localized input
  (`"1,5"`, `"1.234,50"`) is rejected: parse it in the front end.
- **Store amounts in FieldtypeDecimal fields** (`digits` 12+, `precision` 2, or the
  currency's scale), never in Float fields. JsonApi returns them as strings, which is what the
  front ends should send back. Store the currency code (`EUR`) next to amounts when a record
  can be in more than one currency.
- **Do the arithmetic here, not with `+`, `*` and `round()`.** `(float) $a + (float) $b`
  is how totals end up 0.01 off. Use `sum()`, `multiply()`, `percent()`, `tax()`, or
  `number()` for brick/math arithmetic of your own, rounding with `decimal()` at the end.
- **Document totals come from `totals()`.** It rounds line amounts, computes VAT per rate
  (per the `taxRounding` setting) and is what `$pdf->totals()` uses. Save its `net`, `tax`
  and `total` on the record when the document is issued, so the PDF, email and API show the
  stored numbers; don't recompute an issued document.
- **JSON consumers read `rates`, not `taxes`.** PHP turns rate keys like `"20"` into ints,
  so `taxes` (rate => amount, for templates) can encode as a list. `rates` is always a list
  of `{rate, base, tax}`.
- **Splitting money uses `split()` or `allocate()`**, which give leftover cents to the first
  parts, so the parts always add up. Never divide and round each part.
- **One currency per calculation.** Methods take an optional ISO code (default: the setting)
  that sets the decimal places. Nothing converts between currencies; exchange rates are a
  feature module's job (`multiply()` by the rate, then `decimal()` in the target currency).
- **Formatting is for server output only** (PDFs, emails, exports, messages). Office and
  the PWA format the decimal strings with `Intl.NumberFormat`, which follows the user's locale.
- **Errors are loud:** an invalid amount, unknown currency, negative tax rate or bad option
  throws `WireException`. Validate input first (Validation `numeric`, ability JSON Schema).

## Settings

Modules → Configure → Money: default currency (ISO 4217), rounding (half up, or half even),
VAT in document totals (per rate from the summed base, the EN 16931 rule, or per line,
summed), and formatting (decimal point, thousands separator, currency as code, symbol or
none, before or after the amount). A preview shows the saved settings applied.

## Testing

```bash
.agents/skills/processwire-money/scripts/money-smoke-test.sh
```

## Updating the library

```bash
ddev exec -d /var/www/html/site/modules/Money composer update --no-dev
```

Then run the smoke test and commit `vendor/` and `composer.lock`. brick/math is pinned to
`~0.13.0` because brick/money 0.10 triggers deprecation notices with brick/math 0.14; lift the
pin when a brick/money release supports 0.14 (then use the `RoundingMode::HalfUp` case names).
