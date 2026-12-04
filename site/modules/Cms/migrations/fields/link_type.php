<?php

namespace ProcessWire;

/**
 * Field link_type
 *
 * Menu item: what it links to, a page of the website (link_page) or another address
 * (link_url). The template shows only the matching field (showIf on the option ids).
 */
return [
	'type' => 'options',
	'label' => 'Link to',
	'inputfieldClass' => 'InputfieldRadios',
	'optionColumns' => 1,
	'required' => 1,
	'defaultValue' => 1,
	'options' => [
		1 => 'page|A page of this website',
		2 => 'url|Another address (URL)',
	],
];
