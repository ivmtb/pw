<?php

namespace ProcessWire;

/**
 * OpenAPI details for this module's endpoints, keyed by file path relative to api/
 * (without .php and method suffix). Summary and description come from each file's
 * docblock. See site/modules/ApiRouter/README.md → "Metadata reference".
 */

// One entry, as returned by PageActivityLog::entryToArray()
$entry = [
	'id' => 'integer',
	'message' => 'string',
	'created' => 'string', // ISO 8601
	'createdUser' => ['id' => 'integer', 'name' => 'string'],
];

return [
	'[id]' => [
		'pathParameters' => ['id' => 'integer'],
		'get' => [
			'parameters' => ['limit' => 'integer', 'start' => 'integer'],
			'responses' => [
				200 => [
					'items' => 'array', // [entry, …] newest first
					'total' => 'integer',
					'start' => 'integer',
					'limit' => 'integer',
				],
			],
		],
		'post' => [
			'requestBody' => ['message' => 'string'],
			'responses' => [
				201 => $entry,
			],
		],
	],
	'[id]/[entry]' => [
		'pathParameters' => ['id' => 'integer', 'entry' => 'integer'],
		'delete' => [
			'responses' => [
				200 => ['success' => 'boolean', 'id' => 'integer'],
			],
		],
	],
];
