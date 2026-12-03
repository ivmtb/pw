<?php

namespace ProcessWire;

/**
 * Mailer template: invoice
 *
 * Cover email for an invoice. Takes the same data as the Pdf module's invoice template, so
 * one array builds both:
 *
 *   $mailer->template('invoice', $data)->to($email)->attachPdf('invoice', $data, "Invoice-{$data['number']}.pdf")->send();
 *
 * Data (Pdf invoice keys used here, plus email-only keys):
 *   number      string  invoice number (required)
 *   date        mixed   issue date
 *   dueDate     mixed   payment due date
 *   currency    string  e.g. 'EUR', 'RSD'
 *   seller      array   name, contact (person signing the email)
 *   buyer       array   name, contact (person the email greets)
 *   totals      array   `total` is shown as the amount due; computed from items with the Pdf module when missing
 *   items       array   line items, only used to compute the total
 *   payment     array   bankAccount, reference (optional)
 *   message     string  personal note from the sender, plain text (email only, optional)
 *   url         string  link to view or pay the invoice online (email only, optional)
 *   lang        string  language code for <html lang> (optional)
 *   labels      array   overrides for any label below
 *
 * @var Mailer $mailer
 * @var array $data
 * @var array $brand
 */

$labels = ($data['labels'] ?? []) + [
	'subject' => 'Invoice %1$s from %2$s',
	'title' => 'Invoice %s',
	'greeting' => 'Hi %s,',
	'greetingNoName' => 'Hello,',
	'intro' => 'Please find invoice %1$s from %2$s attached.',
	'number' => 'Invoice',
	'date' => 'Issue date',
	'dueDate' => 'Due date',
	'total' => 'Amount due',
	'bankAccount' => 'Account',
	'reference' => 'Reference',
	'button' => 'View invoice',
	'thanks' => 'Thank you for your business.',
];
$seller = $data['seller'] ?? [];
$buyer = $data['buyer'] ?? [];
$payment = $data['payment'] ?? [];
$number = (string) ($data['number'] ?? '');
$sellerName = (string) (($seller['name'] ?? '') ?: $brand['name']);
$contact = trim((string) ($buyer['contact'] ?? ''));
$total = $mailer->documentTotal($data);

$subject = sprintf($labels['subject'], $number, $sellerName);
$preheader = $total !== null
	? $labels['total'] . ': ' . $mailer->money($total, (string) ($data['currency'] ?? '')) . (empty($data['dueDate']) ? '' : ' · ' . $labels['dueDate'] . ': ' . $mailer->date($data['dueDate']))
	: sprintf($labels['intro'], $number, $sellerName);
?>
<h1><?= $mailer->e(sprintf($labels['title'], $number)) ?></h1>
<p><?= $mailer->e($contact !== '' ? sprintf($labels['greeting'], $contact) : $labels['greetingNoName']) ?></p>
<p><?= $mailer->e(sprintf($labels['intro'], $number, $sellerName)) ?></p>
<?= $mailer->paragraphs($data['message'] ?? '') ?>
<?= $mailer->summary([
	$labels['number'] => $number,
	$labels['date'] => $mailer->date($data['date'] ?? null),
	$labels['dueDate'] => $mailer->date($data['dueDate'] ?? null),
	$labels['bankAccount'] => $payment['bankAccount'] ?? '',
	$labels['reference'] => $payment['reference'] ?? '',
	$labels['total'] => $total === null ? '' : $mailer->money($total, (string) ($data['currency'] ?? '')),
], $labels['total']) ?>
<?php if (!empty($data['url'])): ?>
<?= $mailer->button($data['url'], $labels['button']) ?>
<?php endif ?>
<p><?= $mailer->e($labels['thanks']) ?></p>
<p><?= $mailer->lines(implode("\n", array_filter([$seller['contact'] ?? '', $sellerName]))) ?></p>
