<?php

namespace ProcessWire;

/**
 * Ability: cms/get-item (MCP tool "get_item" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Get a collection item',
	'description' => 'One item of a collection with its field values, by ID or name.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'get_item'],
	'input' => [
		'type' => 'object',
		'required' => ['collection', 'item'],
		'properties' => [
			'collection' => ['type' => 'string'],
			'item' => ['type' => ['integer', 'string'], 'description' => 'Item ID or name'],
			'fields' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only these fields (default: all)'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->getItem($input['collection'], $input['item'], $input['fields'] ?? null);
	},
];
