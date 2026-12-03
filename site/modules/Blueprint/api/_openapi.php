<?php

namespace ProcessWire;

/**
 * OpenAPI details for this module's endpoints, keyed by file path relative to api/
 * (without .php and method suffix). Summary and description come from each file's
 * docblock. See site/modules/ApiRouter/README.md → "Metadata reference".
 */
return [
	'items' => [
		'get' => [
			'responses' => [
				200 => [
					'items' => 'array', // [{id: integer, title: string, summary: string, created: string}]
					'total' => 'integer',
				],
			],
		],
	],
];
