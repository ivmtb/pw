<?php

namespace ProcessWire;

/**
 * Mailer template: offer
 *
 * Cover email for an offer (quote). Takes the same data as the Pdf module's offer template,
 * so one array builds both:
 *
 *   $mailer->template('offer', $data)->to($email)->attachPdf('offer', $data, "Offer-{$data['number']}.pdf")->send();
 *
 * Data (Pdf offer keys used here, plus email-only keys):
 *   number      string  offer number (required)
 *   date        mixed   offer date
 *   validUntil  mixed   last day the offer is valid
 *   title       string  what the offer is for, e.g. "Website redesign" (optional)
 *   currency    string  e.g. 'EUR', 'RSD'
 *   seller      array   name, contact (person signing the email)
 *   buyer       array   name, contact (person the email greets)
 *   totals      array   `total` is shown; computed from items with the Pdf module when missing
 *   items       array   line items, only used to compute the total
 *   message     string  personal note from the sender, plain text (email only, optional)
 *   url         string  link to view or accept the offer online (email only, optional)
 *   lang        string  language code for <html lang> (optional)
 *   labels      array   overrides for any label below
 *
 * @var Mailer $mailer
 * @var array $data
 * @var array $brand
 */

$labels = ($data['labels'] ?? []) + [
	'subject' => 'Offer %1$s from %2$s',
	'subjectTitle' => 'Offer %1$s: %2$s',
	'title' => 'Offer %s',
	'greeting' => 'Hi %s,',
	'greetingNoName' => 'Hello,',
	'intro' => 'Please find attached our offer %s.',
	'introTitle' => 'Please find attached our offer %1$s for %2$s.',
	'number' => 'Offer',
	'date' => 'Date',
	'validUntil' => 'Valid until',
	'total' => 'Total',
	'button' => 'View offer',
	'questions' => 'We\'re happy to answer any questions or adjust the offer to your needs.',
];
$seller = $data['seller'] ?? [];
$buyer = $data['buyer'] ?? [];
$number = (string) ($data['number'] ?? '');
$title = trim((string) ($data['title'] ?? ''));
$sellerName = (string) (($seller['name'] ?? '') ?: $brand['name']);
$contact = trim((string) ($buyer['contact'] ?? ''));
$total = $mailer->documentTotal($data);
$intro = $title !== '' ? sprintf($labels['introTitle'], $number, $title) : sprintf($labels['intro'], $number);

$subject = $title !== '' ? sprintf($labels['subjectTitle'], $number, $title) : sprintf($labels['subject'], $number, $sellerName);
$preheader = $intro;
?>
<h1><?= $mailer->e($title !== '' ? $title : sprintf($labels['title'], $number)) ?></h1>
<p><?= $mailer->e($contact !== '' ? sprintf($labels['greeting'], $contact) : $labels['greetingNoName']) ?></p>
<p><?= $mailer->e($intro) ?></p>
<?= $mailer->paragraphs($data['message'] ?? '') ?>
<?= $mailer->summary([
	$labels['number'] => $number,
	$labels['date'] => $mailer->date($data['date'] ?? null),
	$labels['validUntil'] => $mailer->date($data['validUntil'] ?? null),
	$labels['total'] => $total === null ? '' : $mailer->money($total, (string) ($data['currency'] ?? '')),
], $labels['total']) ?>
<?php if (!empty($data['url'])): ?>
<?= $mailer->button($data['url'], $labels['button']) ?>
<?php endif ?>
<p><?= $mailer->e($labels['questions']) ?></p>
<p><?= $mailer->lines(implode("\n", array_filter([$seller['contact'] ?? '', $sellerName]))) ?></p>
