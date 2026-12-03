<?php

namespace ProcessWire;

/**
 * Pdf template: invoice
 *
 * Data:
 *   number       string  invoice number (required)
 *   date         mixed   issue date (timestamp, date string or DateTime)
 *   dueDate      mixed   payment due date
 *   serviceDate  mixed   delivery/service date (optional)
 *   currency     string  e.g. 'EUR', 'RSD'
 *   seller       array   name, address, taxId, regNo, email, phone (see _party.php)
 *   buyer        array   same keys as seller
 *   logo         string  image file path or URL (optional)
 *   items        array   line items (see _items.php)
 *   totals       array   optional precomputed totals (see Pdf::totals()); computed from items when missing
 *   payment      array   bankAccount, bankName, reference (all optional)
 *   notes        string  plain text under the totals (optional)
 *   labels       array   overrides for any label below (translate the template without copying it)
 *
 * @var Pdf $pdf
 * @var array $data
 */

$labels = ($data['labels'] ?? []) + [
	'title' => 'Invoice',
	'date' => 'Issue date',
	'dueDate' => 'Due date',
	'serviceDate' => 'Service date',
	'seller' => 'From',
	'buyer' => 'Bill to',
	'payment' => 'Payment details',
	'bankAccount' => 'Account',
	'bankName' => 'Bank',
	'reference' => 'Reference',
	'notes' => 'Notes',
	'page' => 'Page',
];
$seller = $data['seller'] ?? [];
$buyer = $data['buyer'] ?? [];
$payment = $data['payment'] ?? [];
$currency = (string) ($data['currency'] ?? '');
$logo = (string) ($data['logo'] ?? '');
$number = (string) ($data['number'] ?? '');
$footer = implode(' · ', array_filter([
	$seller['name'] ?? '',
	empty($seller['taxId']) ? '' : ($labels['taxId'] ?? 'Tax ID') . ' ' . $seller['taxId'],
	$seller['email'] ?? '',
]));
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
	</td>
</tr></table>

<table class="layout gap-lg"><tr>
	<td class="party" style="width: 48%;"><?= $pdf->renderHtml('_party', ['party' => $seller, 'label' => $labels['seller'], 'labels' => $labels]) ?></td>
	<td style="width: 4%;"></td>
	<td class="party" style="width: 48%;"><?= $pdf->renderHtml('_party', ['party' => $buyer, 'label' => $labels['buyer'], 'labels' => $labels]) ?></td>
</tr></table>

<table class="layout gap"><tr>
	<td style="width: 55%;"></td>
	<td style="width: 45%;">
		<table class="meta">
			<?php foreach (['date', 'serviceDate', 'dueDate'] as $key): ?>
				<?php if (!empty($data[$key])): ?>
					<tr><td class="key"><?= $pdf->e($labels[$key]) ?></td><td class="value"><?= $pdf->e($pdf->date($data[$key])) ?></td></tr>
				<?php endif ?>
			<?php endforeach ?>
		</table>
	</td>
</tr></table>

<?= $pdf->renderHtml('_items', [
	'items' => $data['items'] ?? [],
	'totals' => $data['totals'] ?? null,
	'currency' => $currency,
	'labels' => $labels,
]) ?>

<?php if (array_filter($payment)): ?>
	<div class="section">
		<h3><?= $pdf->e($labels['payment']) ?></h3>
		<table class="meta" style="width: 60%;">
			<?php foreach (['bankAccount', 'bankName', 'reference'] as $key): ?>
				<?php if (!empty($payment[$key])): ?>
					<tr><td class="key" style="width: 30%;"><?= $pdf->e($labels[$key]) ?></td><td><strong><?= $pdf->e($payment[$key]) ?></strong></td></tr>
				<?php endif ?>
			<?php endforeach ?>
		</table>
	</div>
<?php endif ?>

<?php if (!empty($data['notes'])): ?>
	<div class="section">
		<h3><?= $pdf->e($labels['notes']) ?></h3>
		<p class="muted"><?= $pdf->lines($data['notes']) ?></p>
	</div>
<?php endif ?>

</body>
</html>
