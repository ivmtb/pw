<?php

namespace ProcessWire;

/**
 * Template: basic-page
 *
 * Return the template settings for $rm->setTemplateData(). 'fields' adds the listed fields
 * in this order and keeps any others; use 'fields-' to also remove fields that are not listed.
 * Headless site: no template file.
 */
return [
	'fields' => [
		'title',
		'summary',
		'body',
		'image',
	],
];
