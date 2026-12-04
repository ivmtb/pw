<?php

namespace ProcessWire;

/**
 * Template website_menu_item
 *
 * One menu entry: link_type says whether it links to a page of the website (link_page) or
 * another address (link_url); the other field is hidden. Child items form a submenu.
 */
return [
	'label' => 'Website menu item',
	'icon' => 'link',
	'fields' => [
		'title' => ['label' => 'Label'],
		'link_type',
		'link_page' => ['showIf' => 'link_type=1', 'requiredIf' => 'link_type=1', 'required' => 1],
		'link_url' => ['showIf' => 'link_type=2', 'requiredIf' => 'link_type=2', 'required' => 1],
		'new_tab',
	],
	'parentTemplates' => [
		'website_menu',
		'website_menu_item',
	],
	'childTemplates' => [
		'website_menu_item',
	],
];
