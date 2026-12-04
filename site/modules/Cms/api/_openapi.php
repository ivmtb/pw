<?php

namespace ProcessWire;

/**
 * OpenAPI details for the Cms endpoints, keyed by file path relative to api/ (without .php
 * and method suffix). Summary and description come from each file's docblock.
 * See site/modules/ApiRouter/README.md → "Metadata reference".
 *
 * websites/… is public (guest); me/… needs a login.
 */
$page = [
	'id' => 'integer',
	'name' => 'string',
	'title' => 'string',
	'template' => 'string',
	'url' => 'string', // relative to the website: "/", "/about/team/"
	'parentId' => 'integer',
	'sort' => 'integer',
	'created' => 'string',
	'modified' => 'string',
	'publishedAt' => 'string',
	'fields' => 'object', // field values, same format as /api/pw/
];
$item = $page;
unset($item['url']);

return [
	'mcp/[site]' => [
		'pathParameters' => ['site' => 'string'],
		'post' => [
			'auth' => true,
			'operation' => [
				'requestBody' => [
					'required' => true,
					'description' => 'One JSON-RPC 2.0 message (MCP: initialize, ping, tools/list, tools/call)',
					'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['jsonrpc', 'method']]]],
				],
				'responses' => [
					'200' => ['description' => 'JSON-RPC response', 'content' => ['application/json' => ['schema' => ['type' => 'object']]]],
					'202' => ['description' => 'Notification accepted (no body)'],
					'401' => ['description' => 'No or invalid API key'],
					'403' => ['description' => 'The user lacks the cms-mcp-use permission'],
					'404' => ['description' => 'Unknown website, or one the user can\'t manage'],
				],
			],
		],
	],
	'me/websites' => [
		'get' => [
			'auth' => true,
			'responses' => [
				200 => [
					'items' => 'array', // [{id, name, title, published, hidden, role: "admin"|"editor", languages: string[], pageTemplates: string[], pagesId, collections: [{id, name, title, published, itemTemplate, columns: string[], sort}], menus: [{id, name, title}], mcpUrl: string|null}]
				],
			],
		],
	],
	'websites/[site]' => [
		'pathParameters' => ['site' => 'string'],
		'get' => [
			'responses' => [
				200 => [
					'id' => 'integer',
					'name' => 'string',
					'title' => 'string',
					'modified' => 'string',
					'languages' => 'array', // language names, default first
					'defaultLanguage' => 'string',
					'fields' => 'object',
					'collections' => 'array', // [{name, title, itemTemplate}]
					'menus' => 'array', // [{name, title}]
				],
			],
		],
	],
	'websites/[site]/pages' => [
		'pathParameters' => ['site' => 'string'],
		'get' => [
			'parameters' => [
				'path' => 'string', // "/about/team/": one page; "/" is the home page
				'fields' => 'string', // "a,b", "*" or "" (none)
			],
			'responses' => [
				200 => [
					'total' => 'integer', // without ?path
					'items' => 'array', // without ?path: pages in tree order
				] + $page, // with ?path: one page
			],
		],
	],
	'websites/[site]/collections/[collection]' => [
		'pathParameters' => ['site' => 'string', 'collection' => 'string'],
		'get' => [
			'parameters' => [
				'limit' => 'integer',
				'start' => 'integer',
				'sort' => 'string',
				'q' => 'string',
				'selector' => 'string',
				'fields' => 'string',
			],
			'responses' => [
				200 => [
					'total' => 'integer',
					'start' => 'integer',
					'limit' => 'integer',
					'items' => 'array', // items: id, name, title, template, parentId, sort, created, modified, publishedAt, fields
				],
			],
		],
	],
	'websites/[site]/collections/[collection]/[item]' => [
		'pathParameters' => ['site' => 'string', 'collection' => 'string', 'item' => 'string'],
		'get' => [
			'parameters' => ['fields' => 'string'],
			'responses' => [200 => $item],
		],
	],
	'websites/[site]/menus/[menu]' => [
		'pathParameters' => ['site' => 'string', 'menu' => 'string'],
		'get' => [
			'responses' => [
				200 => [
					'name' => 'string',
					'title' => 'string',
					'items' => 'array', // [{id, title, type: "page"|"url", url, pageId, newTab, children: [...]}]
				],
			],
		],
	],
];
