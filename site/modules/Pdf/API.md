# Pdf

The Pdf module turns PHP/HTML templates into PDF files with [mPDF](https://mpdf.github.io/).
Other modules call it to produce invoices, offers, reports and any other printable
document. It is not autoloaded; get it when you need it:

```php
$pdf = $modules->get('Pdf'); // or wire()->modules->get('Pdf')
```

A template is a PHP file that outputs HTML + CSS. It is passed by name (built-in or site
template) or by file path:

```php
$bytes = $pdf->render('invoice', $data);                  // templates/invoice.php
$bytes = $pdf->render(__DIR__ . '/pdf/delivery-note.php', $data); // your module's own template
```

---

## Rendering

| Method | Returns | Description |
|---|---|---|
| `render(string $template, array $data = [], array $options = [])` | `string` | PDF bytes |
| `save(string $template, array $data, string $file, array $options = [])` | `string` | Writes the PDF to `$file` (creates the directory), returns the path |
| `fromHtml(string $html, array $options = [])` | `string` | PDF bytes from an HTML string, no template |
| `renderHtml(string $template, array $data = [])` | `string` | The template's HTML without converting it (previews, debugging). Hookable |
| `response(string $bytes, string $filename = 'document.pdf', bool $download = false)` | `string` | Sets `Content-Type`/`Content-Disposition` headers and returns the bytes, for ApiRouter endpoints |
| `mpdf(array $options = [])` | `\Mpdf\Mpdf` | A configured mPDF instance for what `render()` doesn't cover (several documents in one file, importing PDF pages, bookmarks) |

```php
// Save to a page's files field
$file = $pdf->save('invoice', $data, $page->filesPath() . "invoice-{$data['number']}.pdf");
$page->of(false);
$page->invoice_pdf->add($file);
$page->save('invoice_pdf');

// Email it (Mailer module): the invoice email takes the same $data
$modules->get('Mailer')->template('invoice', $data)->to($email)
	->attachPdf('invoice', $data, "Invoice-{$data['number']}.pdf")->send();

// Stream from an ApiRouter endpoint (site/modules/Invoices/api/[id]/pdf.get.php)
$pdf = $modules->get('Pdf');
return $pdf->response($pdf->render('invoice', $apiModule->invoiceData($invoice)), "invoice-$number.pdf");
```

### Options

`$options` are [mPDF config keys](https://mpdf.github.io/reference/mpdf-variables/overview.html)
merged over the module defaults, plus four document settings:

| Key | Default | Description |
|---|---|---|
| `format` | module setting (`A4`) | `'A4'`, `'A4-L'` (landscape), `'Letter'`, `[210, 297]` (mm) |
| `orientation` | `'P'` | `'P'` or `'L'` |
| `default_font` | module setting (`liberationsans`) | mPDF font name |
| `default_font_size` | `10` | pt |
| `margin` | settings (15 mm) | mm, like CSS: `20`, `[20, 15]`, `[20, 15, 25, 15]` (top, right, bottom, left). Top/bottom grow automatically to fit a header/footer |
| `margin_top`, `margin_right`, `margin_bottom`, `margin_left` | settings | mm, one side; wins over `margin` |
| `margin_header`, `margin_footer` | settings (10 mm) | Distance from the page edge to the header/footer |
| `spacing` | setting (`normal`) | `'compact'` (×0.75), `'normal'`, `'relaxed'` (×1.3) or a factor: scales every CSS margin and padding (mm, pt, px). Font sizes don't change |
| `fontDir` | | string or array of folders with extra `.ttf` files, searched before mPDF's own |
| `fontdata` | | extra fonts: `['inter' => ['R' => 'Inter-Regular.ttf', 'B' => 'Inter-Bold.ttf']]`, then `font-family: inter` in CSS |
| `title`, `author`, `subject` | | PDF metadata |
| `watermark` | | Diagonal watermark text, e.g. `'DRAFT'` |

```php
$pdf->render('default', $data, ['format' => 'A4-L', 'watermark' => 'DRAFT', 'title' => 'Report']);
```

---

## Templates

| Method | Returns | Description |
|---|---|---|
| `templateFile(string $template)` | `string` | Resolves a name or path to a file. Throws `WireException` if not found |
| `templates()` | `array` | Available template names => paths (site and built-in, without `_` partials and `.sample.php` files) |
| `templateDirs()` | `array` | Folders searched for names, highest priority first |
| `sampleData(string $template)` | `array` | Data from `{name}.sample.php` next to the template, `[]` if there is none |
| `preview(string $template, bool $html = false)` | `never` | Sends the template rendered with its sample data (PDF, or HTML before conversion) and exits |

Resolution:

1. Contains `/` or ends in `.php` → a file path, used as is.
2. A name → `site/pdf/{name}.php` (site templates; a file with a built-in's name overrides it).
3. Then `site/modules/Pdf/templates/{name}.php` (built-in).

Built-in templates:

| Name | For | Main data keys |
|---|---|---|
| `default` | Letters, reports, exports: header and footer on every page, your HTML in between | `title`, `subtitle`, `body` (HTML), `company`, `logo`, `date`, `footer` |
| `invoice` | Invoices | `number`, `date`, `dueDate`, `serviceDate`, `currency`, `seller`, `buyer`, `items`, `totals`, `payment`, `notes`, `logo`, `labels` |
| `offer` | Offers, quotes, proposals | `number`, `date`, `validUntil`, `title`, `intro`, `currency`, `seller`, `buyer`, `items`, `totals`, `terms`, `notes`, `signature`, `logo`, `labels` |

Each template's docblock lists every key, and its `{name}.sample.php` file is a complete
example. Shared shapes:

```php
$party = [ // seller, buyer, company
	'name' => 'Acme d.o.o.',
	'address' => "Main street 1\n11000 Belgrade", // multi-line
	'taxId' => '109876543', 'regNo' => '21234567',
	'email' => 'office@acme.test', 'phone' => '+381 11 123 4567', 'contact' => 'Ana Anić',
];
$item = [
	'description' => 'Consulting', 'details' => 'Optional second line',
	'quantity' => 3, 'unit' => 'h', 'price' => 50.0, // net unit price
	'discount' => 10, 'taxRate' => 20, // percent, optional
];
```

`labels` overrides any visible label, so one template serves every language:
`'labels' => ['title' => 'Faktura', 'dueDate' => 'Rok plaćanja', 'total' => 'Ukupno']`.

### Writing a template

Inside a template these variables exist: each `$data` key as its own variable (`$number`,
`$items`…), `$data` itself, `$pdf` (this module) and the ProcessWire API variables.

```php
<?php namespace ProcessWire;
/** @var Pdf $pdf  @var array $data */
?>
<html><head>
<?= $pdf->baseCss() ?>
<style>
	@page { header: html_pageHeader; footer: html_pageFooter; }
</style>
</head><body>
<htmlpageheader name="pageHeader"><table class="page-header"><tr><td><?= $pdf->e($data['title']) ?></td></tr></table></htmlpageheader>
<htmlpagefooter name="pageFooter"><table class="page-footer"><tr><td class="right">{PAGENO} / {nbpg}</td></tr></table></htmlpagefooter>

<h1><?= $pdf->e($data['title']) ?></h1>
<?= $pdf->renderHtml('_items', ['items' => $data['items'], 'currency' => 'EUR']) ?>
</body></html>
```

Don't set page margins in `@page`: they come from the settings and the `margin` option, and
`@page` would override both. Use `@page` only to pick the header and footer. For gaps between
blocks use the `.gap-sm`, `.gap`, `.gap-lg` classes or CSS margins; all of them follow the
Spacing setting.

mPDF rules: lay out columns with tables (no flexbox or grid). Style cells (`td`) rather than
`div`s inside them. Put headers and footers in `<htmlpageheader>`/`<htmlpagefooter>` and
select them with `@page { header: html_{name}; }`. `{PAGENO}` and `{nbpg}` are page
number and page count. Images take local file paths or URLs.

### Previewing

Modules → Configure → Pdf lists every template by name (site and built-in) with **PDF** and
**HTML** preview buttons. A preview renders the template with the array returned by
`{name}.sample.php` in the same folder (`templates/invoice.sample.php`,
`site/pdf/delivery-note.sample.php`). Add a sample file for every new template: it is the
preview data and the documentation of the data shape. Templates passed by path don't appear
in the list.

Partials (built-in, render with `$pdf->renderHtml()`):

| Partial | Variables | Output |
|---|---|---|
| `_party` | `party`, `label`, `labels` | Company/person block; put it in `<td class="party">` |
| `_items` | `items`, `currency`, `totals` (optional), `labels` | Line items table and totals |

---

## Template helpers

| Method | Returns | Description |
|---|---|---|
| `baseCss()` | `string` | `templates/_base.css` in a `<style>` element (monochrome: tables, items, totals) |
| `e(mixed $value)` | `string` | HTML-escape |
| `lines(mixed $value)` | `string` | HTML-escape and keep line breaks (`<br>`) |
| `number($value, int $decimals = 2)` | `string` | Number with the configured separators: `1.234,50` |
| `money($value, string $currency = '')` | `string` | `1.234,50 EUR` |
| `date($value, ?string $format = null)` | `string` | Timestamp, date string or `DateTimeInterface` in the configured format; `''` for empty |
| `spacingFactor($spacing = null)` | `float` | The Spacing setting (or `$spacing`) as a factor |
| `scaleSpacing(string $html, float $factor)` | `string` | Multiplies CSS margins and paddings in the HTML; `fromHtml()` calls it |
| `totals(array $items, string $currency = '', array $options = [])` | `array` | Exact totals from the **Money** module (`Money::totals()`), decimal strings: `['lines' => [i => [net, tax, total]], 'net', 'rates', 'taxes' => [rate => amount], 'tax', 'total', 'currency']` |

Pass `totals` in the data when your module already stores invoice totals, so the PDF shows
exactly the stored numbers; `totals()` is only a fallback.

---

## Settings

Modules → Configure → Pdf. Read as properties (`$pdf->format`).

| Property | Default | Description |
|---|---|---|
| `format` | `A4` | Default paper format |
| `font` | `liberationsans` | Default font: `liberationsans` (Arial metrics), `dejavusans`, `dejavusanscondensed`, `dejavuserif`, `freesans`, `freeserif`. CSS `font-family: Arial` / `Helvetica` also maps to `liberationsans` |
| `marginTop`, `marginRight`, `marginBottom`, `marginLeft` | `15` | Page margins in mm |
| `marginHeader`, `marginFooter` | `10` | Distance from the page edge to the header/footer in mm |
| `spacing` | `normal` | `compact`, `normal`, `relaxed` |
| `dateFormat` | `d.m.Y` | Used by `date()` |
| `decimalPoint` | `,` | Used by `number()`, `money()` |
| `thousandsSep` | `.` | Used by `number()`, `money()` |

---

## Hooks

| Hook | Use |
|---|---|
| `Pdf::renderHtml` | Change the HTML of any template before conversion (`$event->return`), e.g. add a site-wide footer |

---

## Notes

- Errors throw `WireException`: unknown template, missing file, missing `vendor/`.
- mPDF is committed in `vendor/` with only DejaVu and Free* fonts (Latin, Cyrillic, Greek). Other scripts (CJK, Arabic…) need a font added via `fontDir`/`fontdata`.
- mPDF temp files go to `site/assets/cache/Pdf/`.
- Fonts are embedded as subsets, so a one-page invoice is about 60 KB.
- `body` in the `default` template is raw HTML: escape user input before passing it.
- Source: `site/modules/Pdf/Pdf.module.php`, templates in `site/modules/Pdf/templates/`.
