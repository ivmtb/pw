<?php

namespace ProcessWire;

/**
 * Ability: cms/find-items (MCP tool "find_items" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Find collection items',
	'description' => 'Items of a collection (products, posts…): search by title (q), filter with a selector on the item fields ("price<100, category=Chairs"), sort, page through. Returns id, title, status and the requested fields.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'find_items'],
	'input' => [
		'type' => 'object',
		'required' => ['collection'],
		'properties' => [
			'collection' => ['type' => 'string', 'description' => 'Collection name from get_website'],
			'q' => ['type' => 'string', 'description' => 'Title contains'],
			'selector' => ['type' => 'string', 'description' => 'ProcessWire selector on item fields, e.g. "price<100"'],
			'sort' => ['type' => 'string', 'description' => 'e.g. "-created" or "title". Default: the collection\'s sort'],
			'fields' => ['type' => 'string', 'description' => 'Fields to include, comma-separated, "*" for all. Default: title'],
			'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
			'start' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->findItems($input);
	},
];
