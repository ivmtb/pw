# Pdf

Utility module: generates PDFs from PHP/HTML templates with mPDF. Other modules call it for
invoices, offers, reports and other printable documents. It has no schema, endpoints,
abilities or hooks of its own, and does not follow the Blueprint structure.

Full PHP API, options, data shapes and template rules: [API.md](API.md). Workflows (generate,
add a template, endpoint, preview, debug, update mPDF): the `processwire-pdf` skill
(`.agents/skills/processwire-pdf/`).

## Structure

```
site/modules/Pdf/
├── Pdf.module.php      render(), save(), fromHtml(), response(), mpdf() + template helpers
├── Pdf.config.php      defaults: format, font, margins, spacing, dateFormat, decimalPoint, thousandsSep
├── composer.json       mpdf/mpdf, only for updating vendor/
├── fonts/              Liberation Sans (Arial metrics, SIL OFL), the default font
├── vendor/             mPDF, committed to git (fonts trimmed)
└── templates/
    ├── _base.css       shared styles ($pdf->baseCss())
    ├── _party.php      partial: seller/buyer block
    ├── _items.php      partial: line items + totals
    ├── default.php     header + footer, HTML body
    ├── invoice.php
    ├── offer.php
    └── {name}.sample.php  sample data per template (settings preview, data shape reference)
```

## Usage

```php
$pdf = $modules->get('Pdf');
$bytes = $pdf->render('invoice', $data);                           // name: site/pdf/ then templates/
$bytes = $pdf->render(__DIR__ . '/pdf/delivery-note.php', $data);  // path: any file
$file = $pdf->save('offer', $data, $page->filesPath() . 'offer.pdf');
return $pdf->response($bytes, 'invoice-42.pdf');                   // in an ApiRouter endpoint
```

## Rules

- **Where templates go.** A module's own PDF templates live in that module (e.g.
  `site/modules/Invoices/pdf/invoice.php`) and are passed by path. Site-specific templates
  and overrides of built-ins go in `site/pdf/{name}.php` and are passed by name. PDF
  templates are the one kind of markup allowed in this headless site.
- **Data in, PDF out.** Templates only format the data they get. The calling module builds
  `$data` (queries, permissions, totals). Pass stored totals as `totals` instead of letting
  the template recompute them. Compute those totals with the **Money** module
  (`Money::totals()`, the same code `$pdf->totals()` uses), never with floats.
- **Every template gets a `{name}.sample.php`** next to it returning sample data. Modules →
  Configure → Pdf previews templates with it (PDF and HTML buttons).
- **Monochrome:** templates use black, grays and white only (`_base.css`), so they print well
  in black and white and suit any brand. The logo is the only color. Don't add brand colors.
- **Translate with `labels`**, don't copy a template to change its wording.
- **Escape** every value with `$pdf->e()` / `$pdf->lines()`; only `body` in `default` is raw HTML.
- **Margins and spacing come from settings.** Templates never set page margins in `@page` (that
  would override the settings and the `margin` option); `@page` only picks header/footer. Top
  and bottom margins stretch to fit them. Gaps: `.gap-sm`, `.gap`, `.gap-lg` or CSS margins,
  all scaled by the Spacing setting (`spacing` option per document).
- **mPDF CSS:** tables for columns (no flex/grid), style `td` not nested `div`s, headers and
  footers with `<htmlpageheader>`/`<htmlpagefooter>` + `@page { header: html_name; }`.
- **Fonts:** default `liberationsans` from `fonts/` (same metrics as Arial; Arial itself can't
  be redistributed). CSS `Arial`/`Helvetica` map to it. mPDF needs the TTF file of every font
  it uses (to measure and embed text); the server's or reader's installed fonts don't count.
  Don't switch to mPDF core fonts (`mode => 'c'`): they lack č, ć, đ and Cyrillic. Extra fonts:
  put static TTFs in `fonts/` and register them in `mpdf()`, or pass `fontDir` + `fontdata`.
- **Endpoints:** return `$pdf->response(...)`. ApiRouter sends a returned string as is.
  Access control stays with roles/permissions on the endpoint, not in Pdf.
- **mPDF is committed** in `vendor/`, so deploys need no Composer. Only DejaVu and Free* fonts
  are kept (composer.json `trim-fonts` script, ~27 MB instead of ~95 MB), and mPDF's automatic
  font switching per script is off. Text in CJK, Arabic, Hebrew, Thai… won't render: add a font
  with `fontDir`/`fontdata` if a project needs one.
- **Updating mPDF:** `ddev exec -d /var/www/html/site/modules/Pdf composer update --no-dev`
  (fonts are trimmed again automatically), test the templates, commit `vendor/` and `composer.lock`.

## Checking a template

Render to a file and rasterize it (Ghostscript is in the ddev web container):

```bash
ddev exec "gs -q -dNOPAUSE -dBATCH -sDEVICE=png16m -r80 -sOutputFile=/tmp/p-%d.png site/assets/cache/test.pdf"
```

Or call `$pdf->renderHtml($template, $data)` to inspect the HTML.
