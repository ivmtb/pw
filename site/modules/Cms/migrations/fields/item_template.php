<?php

namespace ProcessWire;

/**
 * Field item_template
 *
 * Collection setting: the template of the collection's items (e.g. website_product). Options
 * (value = template name, title = template label) are every non-reserved website_* template,
 * kept in sync by Cms::syncOptions() when templates are saved or deleted.
 */
return [
	'type' => 'options',
	'label' => 'Item template',
	'description' => 'Template of this collection\'s items.',
	'required' => 1,
	'inputfieldClass' => 'InputfieldSelect',
];
