<?php

namespace ProcessWire;

/**
 * Template: home
 *
 * The home page holds the global project settings: 'title' is the project name.
 * 'fields-' sets the exact field list and removes any field not listed.
 * Headless site: no template file.
 */
return [
	'fields-' => [
		'title' => ['label' => 'Project name'],
		'logo',
		'accent_color',
	],
];
