<?php

namespace ProcessWire;

/**
 * Template website_collection
 *
 * A collection of the website (products, blog, team…): its items are children using the
 * template named in item_template. The CMS app builds the list from list_columns and
 * list_sort and the item form from the item template's schema.
 */
return [
	'label' => 'Website collection',
	'icon' => 'database',
	'fields' => [
		'title',
		'item_template' => ['columnWidth' => 34],
		'list_columns' => ['columnWidth' => 33],
		'list_sort' => ['columnWidth' => 33],
	],
	'parentTemplates' => [
		'website',
	],
];
