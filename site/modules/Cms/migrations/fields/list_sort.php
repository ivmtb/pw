<?php

namespace ProcessWire;

/**
 * Field list_sort
 *
 * Collection setting: default sort of the items in the CMS app and the public API.
 */
return [
	'type' => 'text',
	'label' => 'Sort',
	'description' => 'Default order of the items: a field name, "-" for descending, several separated by commas (e.g. "-date" or "category,title").',
	'notes' => 'Leave empty for manual order (drag and drop).',
	'maxlength' => 255,
	'pattern' => '^[a-zA-Z0-9_.,\- ]*$',
];
