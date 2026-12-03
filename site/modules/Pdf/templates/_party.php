<?php

namespace ProcessWire;

/**
 * Partial: a company or person block (seller, buyer, recipient)
 *
 * Use inside a styled cell: <td class="party"><?= $pdf->renderHtml('_party', ['party' => $buyer, 'label' => 'Bill to']) ?></td>
 * (no wrapper element: mPDF styles table cells better than blocks inside them)
 *
 * $party keys (all optional except name):
 *   name, address (multi-line string), taxId, regNo, email, phone, contact
 *
 * @var Pdf $pdf
 * @var array $party
 * @var string $label
 * @var array $labels Optional labels: taxId, regNo, email, phone, contact
 */

$party = $party ?? [];
$label = $label ?? '';
$labels = ($labels ?? []) + [
	'taxId' => 'Tax ID',
	'regNo' => 'Reg. no.',
	'email' => 'Email',
	'phone' => 'Phone',
	'contact' => 'Contact',
];
?>
<?php if ($label !== ''): ?><div class="label"><?= $pdf->e($label) ?></div><?php endif ?>
<div class="party-name"><?= $pdf->e($party['name'] ?? '') ?></div>
<?php if (!empty($party['address'])): ?><div><?= $pdf->lines($party['address']) ?></div><?php endif ?>
<?php foreach (['taxId', 'regNo', 'contact', 'email', 'phone'] as $key): ?>
	<?php if (!empty($party[$key])): ?>
		<div class="small"><span class="muted"><?= $pdf->e($labels[$key]) ?>:</span> <?= $pdf->e($party[$key]) ?></div>
	<?php endif ?>
<?php endforeach ?>
