<?php

namespace ProcessWire;

/**
 * Ability: cms/move-menu-item (MCP tool "move_menu_item" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Move a menu item',
	'description' => 'Move a menu item into another item (a submenu), to the top level (parent 0), and/or to a place among its siblings. Returns the whole menu.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'move_menu_item'],
	'input' => [
		'type' => 'object',
		'required' => ['menu', 'item'],
		'properties' => [
			'menu' => ['type' => 'string'],
			'item' => ['type' => 'integer', 'minimum' => 1],
			'parent' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Menu item to move it into, 0 for the top level. Default: same parent'],
			'position' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Place among the siblings (0 = first). Default: last'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->moveMenuItem($input);
	},
];
