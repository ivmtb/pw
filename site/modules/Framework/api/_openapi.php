<?php

namespace ProcessWire;

/**
 * OpenAPI details for this module's endpoints, keyed by file path relative to api/
 * (without .php and method suffix). Summary and description come from each file's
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
					'links' => 'object', // {admin: string|null, profile: string|null, app: string|null}
				],
			],
		],
	],
];
