<?php

namespace ProcessWire;

/**
 * Field link_page
 *
 * Menu item: the page it links to, chosen from the menu's own website.
 */
return [
	'type' => 'page',
	'label' => 'Page',
	'description' => 'Page of this website the menu item links to.',
	'derefAsPage' => 2, // single page or NullPage
	'inputfield' => 'InputfieldPageListSelect',
	'findPagesSelector' => 'has_parent=page.rootParent.id, template!=website_menu|website_menu_item',
	'labelFieldName' => 'title',
];
