<?php

namespace ProcessWire;

/**
 * OpenAPI details for the Abilities endpoints, keyed by file path relative to api/.
 * Each ability also gets its own typed "run" path from Abilities::getOpenApi().
 */
return [
	'index' => [
		'get' => [
			'parameters' => ['category' => 'string', 'readOnly' => 'boolean', 'mcp' => 'boolean'],
			'responses' => [200 => ['abilities' => 'array', 'total' => 'integer']],
		],
	],
	'[namespace]/[name]' => [
		'pathParameters' => ['namespace' => 'string', 'name' => 'string'],
		'get' => [
			'responses' => [200 => [
				'name' => 'string', 'label' => 'string', 'description' => 'string', 'category' => 'string',
				'input' => 'object', 'output' => 'object', 'annotations' => 'object',
			]],
		],
	],
	'[namespace]/[name]/run' => [
		'pathParameters' => ['namespace' => 'string', 'name' => 'string'],
		'post' => [
			'responses' => [200 => ['result' => 'object']],
			'operation' => [
				'requestBody' => [
					'required' => true,
					'description' => 'The ability input. Each ability\'s own run path has its input schema.',
					'content' => ['application/json' => ['schema' => ['type' => 'object']]],
				],
			],
		],
	],
];
