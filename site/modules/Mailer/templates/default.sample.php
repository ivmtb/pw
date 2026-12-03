<?php

namespace ProcessWire;

/**
 * Sample data for default.php, used by the preview in the module settings.
 */

return [
	'subject' => 'Your export is ready',
	'preheader' => 'The client list you asked for can be downloaded for 7 days.',
	'title' => 'Your export is ready',
	'message' => "Hi Ana,\n\nThe export of 1.284 clients you started at 14:05 has finished. Download it with the button below; the link works for 7 days.",
	'button' => ['url' => 'https://office.example.com/exports/42', 'label' => 'Download export'],
	'note' => 'You get this email because you started the export in Office.',
];
