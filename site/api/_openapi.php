<?php

namespace ProcessWire;

/**
 * OpenAPI details for site endpoints in site/api/, keyed by file path relative to this
 * folder (without .php and method suffix). Summary and description come from each file's
 * docblock. See site/modules/ApiRouter/README.md → "Metadata reference".
 */
return [
	'office' => [
		'get' => [
			'auth' => true,
			'responses' => [
				200 => [
					'siteName' => 'string',
					'logo' => 'string', // absolute URL or null
					'settings' => 'object', // {pageId: integer, template: string} or null
					'links' => 'object', // {admin: string|null, profile: string|null}
				],
			],
		],
	],
];
