<?php

namespace ProcessWire;

/**
 * Ability: cms/trash-item (MCP tool "trash_item" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Trash a collection item',
	'description' => 'Move an item to the trash. It can be restored in the ProcessWire admin.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'trash_item'],
	'input' => [
		'type' => 'object',
		'required' => ['collection', 'item'],
		'properties' => [
			'collection' => ['type' => 'string'],
			'item' => ['type' => ['integer', 'string'], 'description' => 'Item ID or name'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->trashItem($input['collection'], $input['item']);
	},
];
