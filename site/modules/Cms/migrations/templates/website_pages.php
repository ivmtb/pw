<?php

namespace ProcessWire;

/**
 * Template website_pages
 *
 * The website's pages container (one per website, usually named "pages"). Its children use
 * the admin-made website_* page templates; the child named "home" is the website's "/".
 * No childTemplates: the allowed templates differ per website (page_templates setting) and
 * are checked by the Cms addable hook.
 */
return [
	'label' => 'Website pages',
	'icon' => 'sitemap',
	'fields' => [
		'title',
	],
	'parentTemplates' => [
		'website',
	],
];
