<?php

namespace ProcessWire;

/**
 * Template blueprint_items
 *
 * Container for blueprint_item pages. Headless site: templates have no template file.
 * Return the same array you would pass to $rm->setTemplateData(). Refer to other module
 * fields and templates by their full (prefixed) name.
 */
return [
	'label' => 'Blueprint items',
	'icon' => 'folder-open-o',
	'fields' => [
		'title',
	],
	'childTemplates' => [
		'blueprint_item',
	],
	'sortfield' => '-created',
];
