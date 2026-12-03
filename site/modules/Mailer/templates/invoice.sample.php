<?php

namespace ProcessWire;

/**
 * Sample data for invoice.php, used by the preview in the module settings.
 * Same shape as the Pdf module's invoice data (templates/invoice.sample.php there), plus the
 * email-only keys `message` and `url`.
 */

return [
	'number' => 'INV-2026-0042',
	'date' => date('Y-m-d'),
	'dueDate' => date('Y-m-d', strtotime('+15 days')),
	'currency' => 'EUR',
	'seller' => [
		'name' => 'Acme Studio d.o.o.',
		'contact' => 'Đorđe Petrović',
		'email' => 'office@acme.test',
	],
	'buyer' => [
		'name' => 'Čačak Šećer a.d.',
		'contact' => 'Milica Jović',
		'email' => 'nabavka@cacak-secer.test',
	],
	'totals' => ['net' => 3528.0, 'tax' => 669.6, 'total' => 4197.6],
	'payment' => [
		'bankAccount' => '160-0000000123456-78',
		'reference' => '97 42-2026',
	],
	'message' => 'As agreed, the support package is billed for the whole year with a 10% discount.',
	'url' => 'https://app.example.com/invoices/42',
];
