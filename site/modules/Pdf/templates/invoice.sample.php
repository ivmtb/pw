<?php

namespace ProcessWire;

/**
 * Sample data for invoice.php, used by the preview in the module settings.
 * Also a reference for the data shape: copy it when building invoice data in a module.
 */

return [
	'number' => 'INV-2026-0042',
	'date' => date('Y-m-d'),
	'serviceDate' => date('Y-m-d', strtotime('-3 days')),
	'dueDate' => date('Y-m-d', strtotime('+15 days')),
	'currency' => 'EUR',
	'seller' => [
		'name' => 'Acme Studio d.o.o.',
		'address' => "Knez Mihailova 12\n11000 Beograd, Srbija",
		'taxId' => '109876543',
		'regNo' => '21234567',
		'email' => 'office@acme.test',
		'phone' => '+381 11 123 4567',
	],
	'buyer' => [
		'name' => 'Čačak Šećer a.d.',
		'address' => "Žička 7\n32000 Čačak, Srbija",
		'taxId' => '100200300',
		'email' => 'nabavka@cacak-secer.test',
	],
	'items' => [
		['description' => 'CRM implementation', 'details' => "Setup, data import\nand user training", 'quantity' => 1, 'unit' => 'pcs', 'price' => 2400, 'taxRate' => 20],
		['description' => 'Custom reports module', 'quantity' => 16, 'unit' => 'h', 'price' => 45, 'taxRate' => 20],
		['description' => 'Support package (annual)', 'quantity' => 1, 'unit' => 'yr', 'price' => 600, 'discount' => 10, 'taxRate' => 20],
		['description' => 'Hosting', 'quantity' => 12, 'unit' => 'mo', 'price' => 15, 'taxRate' => 0],
	],
	'payment' => [
		'bankAccount' => '160-0000000123456-78',
		'bankName' => 'Example Bank',
		'reference' => '97 42-2026',
	],
	'notes' => "Thank you for your business.\nPlease include the reference number with your payment.",
];
