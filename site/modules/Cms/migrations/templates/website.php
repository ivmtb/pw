<?php

namespace ProcessWire;

/**
 * Template website
 *
 * One page per website, directly under the home page (root). Holds the website's settings;
 * its children are the website's parts: "pages" (website_pages), collections and menus.
 * Access is defined here (../afterData.php) and inherited by every website_* page whose
 * template sets no access of its own.
 *
 * 'fields' adds these fields and keeps any others: a project may add settings fields (social
 * links, analytics id…) to this template in the admin.
 */
return [
	'label' => 'Website',
	'icon' => 'globe',
	'fields' => [
		'title' => ['label' => 'Website name'],
		'logo',
		'summary' => ['label' => 'Description', 'description' => 'Default description for search engines and link previews.'],
		'website_languages' => ['columnWidth' => 50],
		'page_templates' => ['columnWidth' => 50],
	],
	'parentTemplates' => [
		'home',
	],
	'childTemplates' => [
		'website_pages',
		'website_collection',
		'website_menu',
	],
	'useRoles' => 1,
];
