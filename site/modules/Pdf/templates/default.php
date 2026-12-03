<?php

namespace ProcessWire;

/**
 * Pdf template: default
 *
 * Blank document with a header (logo or company name, title) and a footer (text, page
 * numbers) on every page. Use it for letters, reports and exports: pass the content as
 * HTML in `body`.
 *
 * Data (all optional):
 *   title     string  document title, in the header and the first heading
 *   subtitle  string  line under the first heading
 *   body      string  HTML content (not escaped: escape user input before passing it)
 *   company   array   ['name' => …, 'address' => …] shown in the header and footer
 *   logo      string  image file path or URL for the header (replaces the company name there)
 *   date      mixed   timestamp or date string, shown in the header
 *   footer    string  footer text, default: company name and address on one line
 *
 * @var Pdf $pdf
 * @var array $data
 */

$title = (string) ($data['title'] ?? '');
$subtitle = (string) ($data['subtitle'] ?? '');
$company = $data['company'] ?? [];
$logo = (string) ($data['logo'] ?? '');
$date = $pdf->date($data['date'] ?? null);
$footer = (string) ($data['footer'] ?? trim(
	($company['name'] ?? '') . (empty($company['address']) ? '' : ' · ' . preg_replace('/\s*\R\s*/', ', ', trim($company['address']))),
));
?>
<html>
<head>
<?= $pdf->baseCss() ?>
<style>
	@page {
		header: html_pageHeader;
		footer: html_pageFooter;
	}
	.logo { height: 10mm; }
</style>
</head>
<body>

<htmlpageheader name="pageHeader">
	<table class="page-header"><tr>
		<td style="width: 50%;">
			<?php if ($logo !== ''): ?>
				<img class="logo" src="<?= $pdf->e($logo) ?>" alt="">
			<?php else: ?>
				<strong style="color: #111111; font-size: 10pt;"><?= $pdf->e($company['name'] ?? '') ?></strong>
			<?php endif ?>
		</td>
		<td class="right" style="width: 50%;">
			<?= $pdf->e($title) ?><?php if ($date !== ''): ?><br><?= $pdf->e($date) ?><?php endif ?>
		</td>
	</tr></table>
</htmlpageheader>

<htmlpagefooter name="pageFooter">
	<table class="page-footer"><tr>
		<td style="width: 75%;"><?= $pdf->e($footer) ?></td>
		<td class="right" style="width: 25%;">{PAGENO} / {nbpg}</td>
	</tr></table>
</htmlpagefooter>

<?php if ($title !== ''): ?>
	<h1><?= $pdf->e($title) ?></h1>
<?php endif ?>
<?php if ($subtitle !== ''): ?>
	<p class="muted subtitle"><?= $pdf->e($subtitle) ?></p>
<?php endif ?>

<?= $data['body'] ?? '' ?>

</body>
</html>
