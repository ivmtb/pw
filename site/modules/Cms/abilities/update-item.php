<?php

namespace ProcessWire;

/**
 * Ability: cms/update-item (MCP tool "update_item" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Update a collection item',
	'description' => 'Change an item: title, name, published, hidden or field values (only the given ones change).',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'update_item'],
	'input' => [
		'type' => 'object',
		'required' => ['collection', 'item'],
		'properties' => [
			'collection' => ['type' => 'string'],
			'item' => ['type' => ['integer', 'string'], 'description' => 'Item ID or name'],
			'title' => ['type' => 'string', 'minLength' => 1],
			'name' => ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9_.-]*$'],
			'published' => ['type' => 'boolean'],
			'hidden' => ['type' => 'boolean'],
			'fields' => ['type' => 'object', 'description' => 'Field values by name'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->updateItem($input);
	},
];
