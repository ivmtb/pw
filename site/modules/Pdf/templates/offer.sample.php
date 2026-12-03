<?php

namespace ProcessWire;

/**
 * Sample data for offer.php, used by the preview in the module settings.
 * Also a reference for the data shape: copy it when building offer data in a module.
 */

return [
	'number' => 'OF-2026-007',
	'date' => date('Y-m-d'),
	'validUntil' => date('Y-m-d', strtotime('+30 days')),
	'title' => 'CRM for sales and service teams',
	'intro' => "Thank you for your interest. As discussed, here is our offer for a custom CRM\nwith an office dashboard and a mobile app for field staff.",
	'currency' => 'EUR',
	'seller' => [
		'name' => 'Acme Studio d.o.o.',
		'address' => "Knez Mihailova 12\n11000 Beograd, Srbija",
		'taxId' => '109876543',
		'email' => 'office@acme.test',
		'phone' => '+381 11 123 4567',
		'contact' => 'Đorđe Petrović',
	],
	'buyer' => [
		'name' => 'Čačak Šećer a.d.',
		'address' => "Žička 7\n32000 Čačak, Srbija",
		'contact' => 'Milica Jović',
	],
	'items' => [
		['description' => 'Discovery and specification', 'quantity' => 24, 'unit' => 'h', 'price' => 45, 'taxRate' => 20],
		['description' => 'Core and office dashboard', 'details' => 'Customers, deals, tasks, roles and permissions', 'quantity' => 1, 'unit' => 'pcs', 'price' => 6800, 'taxRate' => 20],
		['description' => 'Mobile app (PWA)', 'quantity' => 1, 'unit' => 'pcs', 'price' => 3200, 'discount' => 15, 'taxRate' => 20],
	],
	'terms' => [
		'Delivery within 8 weeks of order confirmation.',
		'Payment: 40% on order, 60% on delivery.',
		'Prices exclude hosting and third-party licences.',
	],
];
