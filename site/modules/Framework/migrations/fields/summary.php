<?php

namespace ProcessWire;

/**
 * Field: summary
 *
 * Site-wide schema in site/RockMigrations/ is not prefixed: fields/summary.php → summary.
 * Return the field settings for $rm->setFieldData(); 'type' is required. Only list settings
 * that differ from the field type's defaults.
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
