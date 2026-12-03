---
name: processwire-pdf
description: Workflows for the Pdf module (site/modules/Pdf), the mPDF wrapper that turns PHP/HTML templates into PDFs (invoices, offers, reports, delivery notes, exports) for other modules. Use when a feature needs to generate, save, attach, email or download a PDF, when adding or changing a PDF template (a module's own, a site template in site/pdf/, or an override of the built-in default/invoice/offer), translating template labels, changing page margins, spacing, paper format or fonts, previewing templates in the module settings, returning a PDF from an ApiRouter endpoint, debugging a PDF whose layout, fonts or characters (č ć đ, Cyrillic) come out wrong, or updating mPDF.
---

# PDFs (Pdf module)

## Source of truth

- `site/modules/Pdf/API.md`: every method, option, setting, data shape and template rule.
- `site/modules/Pdf/AGENTS.md`: structure and rules.
- `site/modules/Pdf/templates/`: the built-in templates, partials (`_party`, `_items`), `_base.css`
  and a `{name}.sample.php` per template (the data shape, by example).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **Data in, PDF out.** The calling module builds `$data` (queries, access, totals); the template
  only formats it. Pass stored totals as `totals` so the PDF shows exactly what is stored.
- **Where templates live:** a module's own templates in that module (`site/modules/Invoices/pdf/`),
  passed **by path**. Site-specific templates and overrides of built-ins in `site/pdf/{name}.php`,
  passed **by name**. Never edit the built-ins for one project: override or copy them.
- **Every template has a `{name}.sample.php`** next to it, returning sample data. It is the
  preview data and the documentation of the data shape.
- **Monochrome.** Black, grays and white from `_base.css`; the logo is the only color.
- **No page margins in `@page`.** Margins come from the settings and the `margin` option; `@page`
  only picks the header and footer. Gaps: `.gap-sm`, `.gap`, `.gap-lg` or CSS margins.
- **Escape everything** with `$pdf->e()` / `$pdf->lines()`. Only `body` in `default` is raw HTML.
- **Translate with `labels`**, don't copy a template to change its wording.
- **Access control** is on the endpoint (roles, permissions, `$page->viewable()`), not in Pdf.
- PDF templates are the only markup allowed in this headless site.

## 1. Generate a PDF from a module

```php
/** @var Pdf $pdf */
$pdf = $this->wire()->modules->get('Pdf');
$data = $this->invoiceData($invoice);               // your module builds the array

$bytes = $pdf->render('invoice', $data);            // string
$file = $pdf->save('invoice', $data, $invoice->filesPath() . "invoice-{$data['number']}.pdf");
```

Then, depending on the feature:

| Want | Do |
|---|---|
| Keep it on the record | `$invoice->of(false); $invoice->invoices_pdf->add($file); $invoice->save('invoices_pdf');` (the file field comes from a migration) |
| Email it | `$modules->get('Mailer')->template('invoice', $data)->to($to)->attachPdf('invoice', $data, 'Invoice-42.pdf')->send();` (the invoice/offer email takes the same `$data`; `processwire-mailer` skill) |
| Download/open in the browser | ApiRouter endpoint, see 4 |
| A temp file | `$pdf->save(..., $config->paths->cache . 'MyModule/...')` and delete it after use |

Build `$data` from the template's sample file: copy `templates/invoice.sample.php`, replace
the values with the record's. Keys a template doesn't use are ignored; missing optional keys
are left out of the PDF.

## 2. Add a template

1. **Pick the place** (rules above): module folder and pass by path, or `site/pdf/{name}.php`
   and pass by name. To change a built-in for this site, copy it to `site/pdf/` with the same
   name: every `render('invoice', …)` then uses the copy.
2. **Start from the closest built-in** (`default` for letters and reports with a header and
   footer, `invoice`/`offer` for documents with line items). Keep:
   - the docblock listing every data key,
   - `<?= $pdf->baseCss() ?>`,
   - `@page { header: html_pageHeader; footer: html_pageFooter; }` (no margins),
   - partials: `<td class="party"><?= $pdf->renderHtml('_party', [...]) ?></td>` and
     `<?= $pdf->renderHtml('_items', ['items' => …, 'currency' => …, 'labels' => $labels]) ?>`.
3. **Write `{name}.sample.php`** next to it, returning realistic data with long values and
   diacritics (č ć đ š ž) so overflow and fonts are tested.
4. **Preview** (see 5) and fix layout.
5. **Document** the template where its module is documented (the module's `AGENTS.md`): name,
   path, what builds its data.

mPDF layout rules (it is not a browser):

| Do | Don't |
|---|---|
| Tables for columns (`<table class="layout">`) | flexbox, grid, floats for layout |
| Style the `td` (padding, background, borders) | style `div`s nested in cells (often ignored) |
| Simple selectors (`.party-name`, `td.line`) | descendant selectors on cells (`.party .name`) |
| `<htmlpageheader>`/`<htmlpagefooter>` + `@page { header: html_name; }` | `position: fixed` headers |
| `{PAGENO}` / `{nbpg}` for page numbers | JavaScript, CSS variables (`var()`) |
| `page-break-inside: avoid` on a table that must stay together | — |
| Local image paths or URLs (`$page->logo->filename`) | SVG with external CSS |

## 3. Adjust a document

| Want | How |
|---|---|
| Other wording / language | `$data['labels'] = ['title' => 'Faktura', 'dueDate' => 'Rok plaćanja', 'total' => 'Ukupno', …]` (keys in the template's docblock) |
| Margins for all PDFs | Modules → Configure → Pdf → Page margins |
| Margins for one PDF | `['margin' => 20]`, `['margin' => [25, 15]]` (top/bottom, left/right), `['margin_left' => 30]` |
| Denser or airier | Spacing setting, or `['spacing' => 'compact' \| 'relaxed' \| 0.8]` |
| Landscape / other paper | `['format' => 'A4-L']`, `['format' => 'Letter']` |
| Draft stamp | `['watermark' => 'DRAFT']` |
| PDF title/author metadata | `['title' => …, 'author' => …]` |
| Another font | Settings → Font, or CSS `font-family` in the template. New font: static TTFs in `site/modules/Pdf/fonts/` registered in `Pdf::mpdf()`, or `fontDir` + `fontdata` options |
| Change every PDF's HTML (e.g. a footer line) | hook `Pdf::renderHtml` (a hook file, `processwire-autoload-hooks`) |
| Several documents in one file, imported PDF pages | `$pdf->mpdf($options)` and mPDF's API directly |

Fonts are embedded, so mPDF needs the font **file**; fonts installed on the server or the
reader's device don't count. Default is Liberation Sans (Arial metrics; Arial itself can't be
redistributed); CSS `Arial`/`Helvetica` map to it. Never use mPDF core fonts (`mode => 'c'`):
no č, ć, đ or Cyrillic.

## 4. Return a PDF from an endpoint

`site/modules/Invoices/api/[id]/pdf.get.php` → `GET /api/invoices/{id}/pdf/`:

```php
<?php

namespace ProcessWire;

/**
 * Invoice as PDF
 *
 * Opens in the browser; ?download=1 saves it instead.
 */

$invoice = $pages->get((int) $params['id']);
if (!$invoice->id || $invoice->template->name !== Invoices::template_invoice || !$invoice->viewable(false)) {
	throw new Wire404Exception('Invoice not found');
}

/** @var Pdf $pdf */
$pdf = $modules->get('Pdf');
$data = $apiModule->invoiceData($invoice);
return $pdf->response($pdf->render('invoice', $data), "invoice-{$data['number']}.pdf", (bool) $input->get('download'));
```

`response()` sets the PDF headers; ApiRouter sends a returned string as is. In the module's
`api/_openapi.php`, document the binary response (no `responses` key, so the default JSON one
isn't added):

```php
'[id]/pdf' => [
	'pathParameters' => ['id' => 'integer'],
	'get' => [
		'parameters' => ['download' => 'boolean'],
		'operation' => ['responses' => ['200' => [
			'description' => 'The invoice as PDF',
			'content' => ['application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']]],
		]]],
	],
],
```

In Office/PWA, open it with the session cookie: `window.open(url)` or an `<a href>` to the
endpoint (cross-origin cookies per `site/modules/Auth/AGENTS.md`), or `fetch(url, {credentials:
'include'})` → `blob()` → object URL when the app needs to handle errors first.

## 5. Preview and check a template

- **Settings preview:** Modules → Configure → Pdf → Templates lists every template by name
  (site and built-in) with **PDF** and **HTML** buttons, rendered with `{name}.sample.php`.
  Templates passed by path don't appear there; preview them with the CLI below.
- **CLI** (prefix `ddev exec`; Ghostscript is in the ddev web container):

```bash
cat <<'EOF' | php index.php --at-stdin
$pdf = $modules->get('Pdf');
$t = 'invoice'; // or a path: $config->paths->siteModules . 'Invoices/pdf/invoice.php'
$data = $pdf->sampleData($t);
file_put_contents($config->paths->cache . 'pdf-check.pdf', $pdf->render($t, $data));
file_put_contents($config->paths->cache . 'pdf-check.html', $pdf->renderHtml($t, $data));
EOF
gs -q -dNOPAUSE -dBATCH -sDEVICE=png16m -r80 -sOutputFile=site/assets/cache/pdf-check-%d.png site/assets/cache/pdf-check.pdf
```

Look at the PNGs (all pages: headers, footers, page breaks, totals alignment), then delete the
files from `site/assets/cache/`. Check fonts with
`preg_match_all('#/BaseFont /[A-Z]+\+([\w-]+)#', $bytes, $m)`: only the intended fonts should
be embedded.

## 6. Debug

| Symptom | Check |
|---|---|
| `Pdf: template not found` | Name has no `/` and no `.php` → looked up in `site/pdf/` then `templates/`. Path → must exist. `$pdf->templates()` lists names |
| Characters missing or as boxes | Font lacks them: CJK, Arabic, Hebrew, Thai aren't bundled (add a font). č ć đ missing → core fonts (`mode => 'c'`) in use |
| Style ignored | mPDF CSS limits (table above): style the `td`, simplify the selector, no `var()`, no flex/grid |
| Padding/background missing on a cell | A more specific rule wins: `.layout td { padding: 0 }` beats `.party`; use `td.party`/`.layout td.party` |
| Margins setting has no effect | The template sets margins in `@page`: remove them |
| Content under the header/footer | Header taller than expected is handled by auto margins; check the template doesn't set `margin_top`/`setAutoTopMargin` itself |
| Wrong numbers or dates format | Settings: decimal point, thousands separator, date format (`$pdf->number()`, `money()`, `date()`) |
| Totals differ from the record | Pass `totals` from the record; `$pdf->totals()` is only a fallback |
| Endpoint returns JSON or garbage instead of a PDF | Return `$pdf->response(...)` (a string); don't `echo` other output in the endpoint |
| `mPDF is missing from vendor/` | `site/modules/Pdf/vendor/` not deployed: it is committed to git, check `.gitignore` (`!site/modules/*/vendor/`) |

## 7. Update mPDF

```bash
ddev exec -d /var/www/html/site/modules/Pdf composer update --no-dev
```

The `trim-fonts` script deletes all fonts except DejaVu and Free* again. Render every template
(5), then commit `vendor/` and `composer.lock`. Bump `version` in `Pdf.module.php` when the
module changes.
