<?php

namespace ProcessWire;

/**
 * Pdf template: offer (quote / proposal)
 *
 * Data:
 *   number      string  offer number (required)
 *   date        mixed   offer date
 *   validUntil  mixed   last day the offer is valid
 *   title       string  subject line, e.g. "Website redesign" (optional)
 *   intro       string  plain text before the items (optional)
 *   currency    string  e.g. 'EUR', 'RSD'
 *   seller      array   name, address, taxId, regNo, email, phone, contact (see _party.php)
 *   buyer       array   same keys as seller
 *   logo        string  image file path or URL (optional)
 *   items       array   line items (see _items.php)
 *   totals      array   optional precomputed totals (see Pdf::totals())
 *   terms       array|string  list of terms (delivery, payment…) or plain text (optional)
 *   notes       string  plain text after the terms (optional)
 *   signature   bool    show signature lines for both parties (default true)
 *   labels      array   overrides for any label below
 *
 * @var Pdf $pdf
 * @var array $data
 */

$labels = ($data['labels'] ?? []) + [
	'title' => 'Offer',
	'date' => 'Date',
	'validUntil' => 'Valid until',
	'seller' => 'From',
	'buyer' => 'Prepared for',
	'terms' => 'Terms',
	'notes' => 'Notes',
	'signSeller' => 'For the supplier',
	'signBuyer' => 'Accepted by the client (name, date, signature)',
	'page' => 'Page',
];
$seller = $data['seller'] ?? [];
$buyer = $data['buyer'] ?? [];
$currency = (string) ($data['currency'] ?? '');
$logo = (string) ($data['logo'] ?? '');
$number = (string) ($data['number'] ?? '');
$terms = $data['terms'] ?? [];
$signature = (bool) ($data['signature'] ?? true);
$footer = implode(' · ', array_filter([$seller['name'] ?? '', $seller['email'] ?? '', $seller['phone'] ?? '']));
?>
<html>
<head>
<?= $pdf->baseCss() ?>
<style>
	@page {
		footer: html_pageFooter;
	}
	.logo { height: 14mm; }
</style>
</head>
<body>

<htmlpagefooter name="pageFooter">
	<table class="page-footer"><tr>
		<td style="width: 70%;"><?= $pdf->e($footer) ?></td>
		<td class="right" style="width: 30%;"><?= $pdf->e($labels['title']) ?> <?= $pdf->e($number) ?> · <?= $pdf->e($labels['page']) ?> {PAGENO}/{nbpg}</td>
	</tr></table>
</htmlpagefooter>

<table class="layout"><tr>
	<td style="width: 55%;">
		<?php if ($logo !== ''): ?>
			<img class="logo" src="<?= $pdf->e($logo) ?>" alt="">
		<?php else: ?>
			<div class="party-name" style="font-size: 14pt;"><?= $pdf->e($seller['name'] ?? '') ?></div>
		<?php endif ?>
	</td>
	<td style="width: 45%;" class="right">
		<div class="doc-title"><?= $pdf->e(mb_strtoupper($labels['title'])) ?></div>
		<div class="doc-number"><?= $pdf->e($number) ?></div>
		<table class="meta gap-sm">
			<?php foreach (['date', 'validUntil'] as $key): ?>
				<?php if (!empty($data[$key])): ?>
					<tr><td class="key right"><?= $pdf->e($labels[$key]) ?></td><td class="value" style="width: 28mm;"><?= $pdf->e($pdf->date($data[$key])) ?></td></tr>
				<?php endif ?>
			<?php endforeach ?>
		</table>
	</td>
</tr></table>

<table class="layout gap-lg"><tr>
	<td class="party" style="width: 48%;"><?= $pdf->renderHtml('_party', ['party' => $buyer, 'label' => $labels['buyer'], 'labels' => $labels]) ?></td>
	<td style="width: 4%;"></td>
	<td class="party" style="width: 48%;"><?= $pdf->renderHtml('_party', ['party' => $seller, 'label' => $labels['seller'], 'labels' => $labels]) ?></td>
</tr></table>

<?php if (!empty($data['title'])): ?>
	<div class="subject"><?= $pdf->e($data['title']) ?></div>
<?php endif ?>
<?php if (!empty($data['intro'])): ?>
	<p><?= $pdf->lines($data['intro']) ?></p>
<?php endif ?>

<?= $pdf->renderHtml('_items', [
	'items' => $data['items'] ?? [],
	'totals' => $data['totals'] ?? null,
	'currency' => $currency,
	'labels' => $labels,
]) ?>

<?php if (!empty($terms)): ?>
	<div class="section">
		<h3><?= $pdf->e($labels['terms']) ?></h3>
		<?php if (is_array($terms)): ?>
			<ol class="terms">
				<?php foreach ($terms as $term): ?><li><?= $pdf->e($term) ?></li><?php endforeach ?>
			</ol>
		<?php else: ?>
			<p><?= $pdf->lines($terms) ?></p>
		<?php endif ?>
	</div>
<?php endif ?>

<?php if (!empty($data['notes'])): ?>
	<div class="section">
		<h3><?= $pdf->e($labels['notes']) ?></h3>
		<p class="muted"><?= $pdf->lines($data['notes']) ?></p>
	</div>
<?php endif ?>

<?php if ($signature): ?>
	<table class="layout signature" style="page-break-inside: avoid;"><tr>
		<td class="line" style="width: 42%;"><?= $pdf->e($labels['signSeller']) ?><?= empty($seller['contact']) ? '' : ': ' . $pdf->e($seller['contact']) ?></td>
		<td style="width: 16%;"></td>
		<td class="line" style="width: 42%;"><?= $pdf->e($labels['signBuyer']) ?></td>
	</tr></table>
<?php endif ?>

</body>
</html>
