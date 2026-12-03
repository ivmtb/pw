# Money

Calculates amounts of money exactly: prices, discounts, VAT, invoice totals, installments.
Ordinary decimal numbers in PHP (floats) can't hold values like 0.1 exactly, which is how
invoice totals end up a cent off. This module works with exact decimals instead, through the
[brick/money](https://github.com/brick/money) library.

```php
$money = $modules->get('Money');

$money->multiply('12.90', 3);      // "38.70"
$money->tax('100.00', 20);         // "20.00"
$money->net('120.00', 20);         // "100.00" (price that includes VAT)
$money->split('100.00', 3);        // ["33.34", "33.33", "33.33"]
$money->format('1234.5', 'EUR');   // "1.234,50 EUR"
```

Amounts are written as text with a dot (`"1234.50"`), the same way ProcessWire's Decimal
fields store them, so they can be saved and sent to Office and the PWA without losing a cent.

`totals()` computes the net amount, VAT per rate and total of invoice, offer or order lines.
The Pdf module uses it for its invoice and offer templates.

## Install

Modules → Refresh → install **Money**. The library is included in the module's `vendor/`
folder, so there is nothing else to install on any server. The Pdf module requires it.

## Settings

Modules → Configure → Money:

- **Default currency**, used when code doesn't name one (it decides the decimal places).
- **Rounding:** half up (0.125 → 0.13, the usual commercial rule) or half even.
- **VAT in document totals:** per rate from the summed amounts (what e-invoicing systems
  expect) or per line.
- **Formatting** for PDFs and emails: decimal point, thousands separator, currency code,
  symbol or none, before or after the amount.

See `AGENTS.md` for conventions and `API.md` for the PHP API.
