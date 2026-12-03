<?php

namespace ProcessWire;

/**
 * Sample data for offer.php, used by the preview in the module settings.
 * Same shape as the Pdf module's offer data (templates/offer.sample.php there), plus the
 * email-only keys `message` and `url`.
 */

return [
	'number' => 'OF-2026-007',
	'date' => date('Y-m-d'),
	'validUntil' => date('Y-m-d', strtotime('+30 days')),
	'title' => 'CRM for sales and service teams',
	'currency' => 'EUR',
	'seller' => [
		'name' => 'Acme Studio d.o.o.',
		'contact' => 'Đorđe Petrović',
	],
	'buyer' => [
		'name' => 'Čačak Šećer a.d.',
		'contact' => 'Milica Jović',
	],
	'totals' => ['net' => 9930.0, 'tax' => 1986.0, 'total' => 11916.0],
	'message' => "Thank you for the meeting on Tuesday. The offer includes the mobile app for field staff we discussed;\nthe reporting module is listed as an option.",
	'url' => 'https://app.example.com/offers/7',
];
