# Pdf

Creates PDF documents (invoices, offers, reports) for the other modules of the site. It is
built on [mPDF](https://mpdf.github.io/) and has three ready templates:

| Template | What it is |
|---|---|
| `default` | Blank page with a header (logo or company name, title, date) and footer (company, page numbers) |
| `invoice` | Invoice with seller, buyer, line items, tax per rate, totals and payment details |
| `offer` | Offer/quote with validity date, intro, line items, terms and signature lines |

All labels can be translated per document, and a site can replace any template with its
own by putting a file of the same name in `site/pdf/`.

Documents are black and white on purpose: they print well on any printer and suit any
client's brand. Add a logo for color.

## Install

Modules → Refresh → install **Pdf**. mPDF is included in the module's `vendor/` folder, so
there is nothing else to install on any server.

Only the fonts for Latin, Cyrillic and Greek are included. To update mPDF, run
`composer update --no-dev` in the module folder and commit the `vendor/` folder.

## Settings

Modules → Configure → Pdf:

- **Paper format**: A4 by default.
- **Font**: Arial-compatible Liberation Sans by default (in `fonts/`, free license; Arial itself
  may not be redistributed). DejaVu Sans, DejaVu Serif and FreeSans/FreeSerif are also
  available. All cover Serbian Latin (č, ć, đ, š,
  ž) and Cyrillic.
- **Page margins**: 15 mm on every side by default, plus the distance of the header and footer
  from the page edge. Pages with a header or footer get extra room automatically.
- **Spacing**: compact, normal or relaxed. Changes the space between and inside blocks, not
  the text size.
- **Date format, decimal point, thousands separator**: how dates and amounts appear,
  `03.12.2026` and `1.234,50` by default.

## Previewing templates

Modules → Configure → Pdf lists all templates with **PDF** and **HTML** preview buttons. Each
preview uses the sample data in the template's `{name}.sample.php` file.

## Using it from code

```php
$pdf = $modules->get('Pdf');
$bytes = $pdf->render('invoice', $data);
```

See `API.md` for the full API and the data each template expects.
