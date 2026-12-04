<?php

namespace ProcessWire;

/**
 * Template website_menu
 *
 * A menu of the website (main, footer…), referenced by its name. Its items are
 * website_menu_item children, nested for submenus.
 */
return [
	'label' => 'Website menu',
	'icon' => 'bars',
	'fields' => [
		'title',
	],
	'parentTemplates' => [
		'website',
	],
	'childTemplates' => [
		'website_menu_item',
	],
];
