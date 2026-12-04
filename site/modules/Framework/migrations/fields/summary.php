<?php

namespace ProcessWire;

/**
 * Field: summary
 *
 * Shared field for any template that needs a short plain-text introduction (Blueprint items,
 * Cms websites…). Each template sets its own label or description in its field context.
 */
return [
	'type' => 'textarea',
	'label' => 'Summary',
	'description' => 'A short introduction to the page, used in page headers, listings and search engine descriptions.',
	'rows' => 3,
	'textformatters' => [
		'TextformatterEntities',
	],
];
