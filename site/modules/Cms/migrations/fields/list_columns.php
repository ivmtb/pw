<?php

namespace ProcessWire;

/**
 * Field list_columns
 *
 * Collection setting: item fields shown as columns in the CMS app's table, in order.
 */
return [
	'type' => 'text',
	'label' => 'List columns',
	'description' => 'Item fields shown in the CMS list, separated by spaces (e.g. "title price category").',
	'notes' => 'Leave empty to show the title only.',
	'maxlength' => 1024,
	'pattern' => '^[a-zA-Z0-9_ ,]*$',
];
