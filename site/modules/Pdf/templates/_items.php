<?php

namespace ProcessWire;

/**
 * Partial: line items table with totals (invoice, offer, order…)
 *
 * Use from a template: <?= $pdf->renderHtml('_items', ['items' => $items, 'currency' => 'EUR', 'labels' => $labels]) ?>
 *
 * $items: list of ['description', 'details' (optional second line), 'quantity', 'unit',
 *   'price' (net unit price), 'discount' (percent, optional), 'taxRate' (percent, optional)]
 * $totals: optional, result of $pdf->totals() or the same shape from your own module;
 *   computed from $items when missing.
 * Discount and tax columns appear only when an item has a discount or tax rate.
 *
 * @var Pdf $pdf
 * @var array $items
 * @var string $currency
 * @var array $totals
 * @var array $labels
 */

$items = array_values($items ?? []);
$currency = (string) ($currency ?? '');
$totals = $totals ?? $pdf->totals($items, $currency);
$labels = ($labels ?? []) + [
	'no' => '#',
	'description' => 'Description',
	'quantity' => 'Qty',
	'unit' => 'Unit',
	'price' => 'Unit price',
	'discount' => 'Disc. %',
	'taxRate' => 'Tax %',
	'amount' => 'Amount',
	'subtotal' => 'Subtotal',
	'tax' => 'Tax',
	'total' => 'Total',
];
$hasDiscount = (bool) array_filter($items, fn($item) => (float) ($item['discount'] ?? 0) !== 0.0);
$hasTax = (bool) array_filter($items, fn($item) => (float) ($item['taxRate'] ?? 0) !== 0.0);
$trimNumber = fn($value) => rtrim(rtrim($pdf->number($value, 2), '0'), $pdf->decimalPoint ?: ',');
?>
<table class="items">
	<thead>
		<tr>
			<th style="width: 6%;"><?= $pdf->e($labels['no']) ?></th>
			<th><?= $pdf->e($labels['description']) ?></th>
			<th class="num" style="width: 9%;"><?= $pdf->e($labels['quantity']) ?></th>
			<th style="width: 8%;"><?= $pdf->e($labels['unit']) ?></th>
			<th class="num" style="width: 14%;"><?= $pdf->e($labels['price']) ?></th>
			<?php if ($hasDiscount): ?><th class="num" style="width: 9%;"><?= $pdf->e($labels['discount']) ?></th><?php endif ?>
			<?php if ($hasTax): ?><th class="num" style="width: 8%;"><?= $pdf->e($labels['taxRate']) ?></th><?php endif ?>
			<th class="num" style="width: 15%;"><?= $pdf->e($labels['amount']) ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ($items as $i => $item): ?>
			<tr>
				<td class="muted"><?= $i + 1 ?></td>
				<td class="description">
					<?= $pdf->e($item['description'] ?? '') ?>
					<?php if (!empty($item['details'])): ?><div class="details"><?= $pdf->lines($item['details']) ?></div><?php endif ?>
				</td>
				<td class="num"><?= $pdf->e($trimNumber($item['quantity'] ?? 1)) ?></td>
				<td><?= $pdf->e($item['unit'] ?? '') ?></td>
				<td class="num"><?= $pdf->money($item['price'] ?? 0) ?></td>
				<?php if ($hasDiscount): ?><td class="num"><?= empty($item['discount']) ? '' : $pdf->e($trimNumber($item['discount'])) ?></td><?php endif ?>
				<?php if ($hasTax): ?><td class="num"><?= $pdf->e($trimNumber($item['taxRate'] ?? 0)) ?></td><?php endif ?>
				<td class="num"><?= $pdf->money($totals['lines'][$i]['net'] ?? 0) ?></td>
			</tr>
		<?php endforeach ?>
	</tbody>
</table>

<table class="layout"><tr>
	<td style="width: 55%;"></td>
	<td style="width: 45%;">
		<table class="totals">
			<tr>
				<td class="key"><?= $pdf->e($labels['subtotal']) ?></td>
				<td class="value"><?= $pdf->money($totals['net'], $currency) ?></td>
			</tr>
			<?php foreach ($totals['taxes'] ?? [] as $rate => $amount): ?>
				<?php if ((float) $rate === 0.0 && (float) $amount === 0.0) continue ?>
				<tr>
					<td class="key"><?= $pdf->e($labels['tax']) ?> <?= $pdf->e($trimNumber($rate)) ?>%</td>
					<td class="value"><?= $pdf->money($amount, $currency) ?></td>
				</tr>
			<?php endforeach ?>
			<tr class="grand">
				<td><?= $pdf->e($labels['total']) ?></td>
				<td class="right"><?= $pdf->money($totals['total'], $currency) ?></td>
			</tr>
		</table>
	</td>
</tr></table>
