---
name: processwire-money
description: Workflows for the Money module (site/modules/Money), exact money arithmetic with brick/money for this headless ProcessWire site - amounts as decimal strings, VAT, invoice/offer/order totals, allocation and formatting. Use when a feature stores or computes prices, amounts, discounts, VAT, line items, document totals, payments, installments, commissions or balances, when choosing a field type for money, when an invoice total is a cent off, when converting a price that includes VAT, splitting an amount, formatting an amount for a PDF, email or export, changing the default currency, rounding or VAT rounding, or updating brick/money.
---

# Money arithmetic (Money module)

## Source of truth

- `site/modules/Money/AGENTS.md`: conventions and rules.
- `site/modules/Money/API.md`: every method, `totals()` items, options and result, settings.
- `processwire-migrations` skill: the Decimal fields that store amounts.
- `processwire-pdf` and `processwire-mailer` skills: documents that show the amounts.

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **No floats for money.** Not in fields (FieldtypeFloat), not in PHP (`+`, `*`, `round()`
  on amounts), not in JSON. Amounts are decimal strings (`"1234.50"`) end to end.
- **Every calculation goes through Money**: `sum()`, `multiply()`, `percent()`, `tax()`,
  `net()`, `split()`, `allocate()`, `totals()`.
- **Issued documents keep their numbers.** Compute totals once with `totals()`, save
  `net`, `tax` and `total` on the record, and pass the stored values to PDFs and emails.
- **Formatting happens at the edge**: `format()` for PDFs, emails and exports; the front ends
  use `Intl.NumberFormat` on the decimal strings.

---

## 1. Store an amount

Money fields are FieldtypeDecimal. Add a currency field only when records can differ in currency.

```php
<?php namespace ProcessWire;
// site/modules/Orders/RockMigrations/fields/total.php
return [
	'type' => 'decimal',
	'label' => 'Total',
	'digits' => 14,       // up to 999 999 999 999.99
	'precision' => 2,     // the currency's scale (Money::scale())
];
```

Saving: `$order->orders_total = $money->decimal($value);`. Reading gives a string, which
JsonApi returns as is. In the front end, zod: `z.string().regex(/^-?\d+(\.\d+)?$/)`, and
send strings back.

## 2. Compute document totals in an endpoint or ability

```php
$money = $modules->get('Money');

$items = [];
foreach ($order->orders_items as $row) {
	$items[] = ['quantity' => $row->qty, 'price' => $row->price, 'discount' => $row->discount, 'taxRate' => $row->tax_rate];
}
$totals = $money->totals($items, ['currency' => $order->orders_currency ?: null]);

$order->of(false);
$order->orders_net = $totals['net'];
$order->orders_tax = $totals['tax'];
$order->orders_total = $totals['total'];
$order->save();

return ['totals' => $totals];   // rates is a list in JSON; don't return `taxes` to clients
```

Retail prices that include VAT: `['pricesIncludeTax' => true]`. Credit notes: negative
quantities. Line VAT vs per-rate VAT: the `taxRounding` setting or option (default
`document`, as e-invoicing systems require).

## 3. Show it in a PDF or email

Pass the stored totals so the document shows exactly the saved numbers:

```php
$data['totals'] = $totals;           // from totals(), or rebuilt from stored fields
$pdf->render('invoice', $data);      // _items.php uses $totals; without it, $pdf->totals($items)
```

In your own templates: `$modules->get('Money')->format($amount, $currency)`.

## 4. Split and allocate

```php
$money->split($invoice->total, 3);                     // installments: ["33.34", "33.33", "33.33"]
$money->allocate($cost, ['sales' => 3, 'ops' => 1]);  // cost centres by ratio, adds up exactly
$money->allocate($payment, [1, 1, 1]);                // equal shares
```

Allocation weighted by amounts (e.g. a document discount across lines): convert the line
amounts to minor units as integer ratios (`(int) (string) $money->number($net)->multipliedBy(100)`).

## 5. Your own arithmetic

```php
$rate = '117.1534';                                               // exchange rate
$rsd = $money->decimal($money->number($eur)->multipliedBy($rate), 'RSD');
```

`number()` is exact and unrounded; round once at the end with `decimal()`.

---

## Testing

```bash
.agents/skills/processwire-money/scripts/money-smoke-test.sh
```

Runs about 40 checks (rounding, VAT, totals, allocation, formatting, errors, Pdf integration)
through ProcessWire, independent of the module settings. Run it after changing the module
or updating the library.

## Debugging

| Symptom | Cause / fix |
|---|---|
| Total is 0.01 off from the PDF/email | Something added floats or rounded per line itself; use `totals()` and pass the stored totals to the document |
| VAT differs by 0.01 from the e-invoicing system | `taxRounding` is `line`; use `document` |
| `Money: '1,5' is not an exact decimal number` | Localized input reached PHP; the front end must send `"1.5"` |
| `Money: unknown currency` | Not an ISO 4217 code (a symbol like `€`, or a typo) |
| `taxes` arrives as a JSON array | PHP int keys; read `rates` instead |
| Deprecation notices from brick/math | brick/math was updated past 0.13; keep the pin in `composer.json` (see AGENTS.md) |

## Updating the library

```bash
ddev exec -d /var/www/html/site/modules/Money composer update --no-dev
.agents/skills/processwire-money/scripts/money-smoke-test.sh
```

Commit `vendor/` and `composer.lock`.
