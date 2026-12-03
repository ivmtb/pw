<?php

namespace ProcessWire;

/**
 * Sample data for default.php, used by the preview in the module settings.
 */

$rows = '';
foreach ([['Čačak Šećer a.d.', 12, 18400], ['Đurđevak d.o.o.', 9, 11250], ['Žitopromet a.d.', 7, 9800], ['Ćirić i sinovi', 4, 3600]] as [$name, $deals, $amount]) {
	$rows .= "<tr><td>$name</td><td class=\"right\">$deals</td><td class=\"right\">" . number_format($amount, 2, ',', '.') . ' EUR</td></tr>';
}

return [
	'title' => 'Monthly sales report',
	'subtitle' => date('F Y'),
	'date' => date('Y-m-d'),
	'company' => [
		'name' => 'Acme Studio d.o.o.',
		'address' => "Knez Mihailova 12\n11000 Beograd, Srbija",
	],
	'body' => '<h2>Summary</h2>'
		. '<p>Sales grew 12% compared to last month. Latin (č ć đ š ž), Cyrillic (Извештај о продаји) and Greek (αβγ) text all print with the default font.</p>'
		. '<h2>Top customers</h2>'
		. '<table class="items"><thead><tr><th>Customer</th><th class="num">Deals</th><th class="num">Revenue</th></tr></thead><tbody>' . $rows . '</tbody></table>'
		. '<h2>Notes</h2>'
		. str_repeat('<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris.</p>', 14),
];
