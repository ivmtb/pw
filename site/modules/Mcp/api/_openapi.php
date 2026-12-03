<?php

namespace ProcessWire;

/**
 * OpenAPI details for the MCP endpoint (see the docblock of index.post.php)
 */
return [
	'index' => [
		'post' => [
			'operation' => [
				'requestBody' => [
					'required' => true,
					'description' => 'One JSON-RPC 2.0 message',
					'content' => ['application/json' => ['schema' => [
						'type' => 'object',
						'required' => ['jsonrpc', 'method'],
						'properties' => [
							'jsonrpc' => ['type' => 'string', 'const' => '2.0'],
							'id' => ['type' => ['integer', 'string']],
							'method' => ['type' => 'string', 'enum' => ['initialize', 'ping', 'tools/list', 'tools/call', 'notifications/initialized']],
							'params' => ['type' => 'object'],
						],
					]]],
				],
				'responses' => [
					'200' => ['description' => 'JSON-RPC response', 'content' => ['application/json' => ['schema' => ['type' => 'object']]]],
					'202' => ['description' => 'Notification accepted (no body)'],
					'401' => ['description' => 'No or invalid API key'],
					'403' => ['description' => 'The user lacks the mcp_use permission'],
				],
			],
		],
	],
];
