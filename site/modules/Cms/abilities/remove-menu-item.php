<?php

namespace ProcessWire;

/**
 * Ability: cms/remove-menu-item (MCP tool "remove_menu_item" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Remove a menu item',
	'description' => 'Remove a menu item (and its submenu) from a menu. Returns the whole menu.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'remove_menu_item'],
	'input' => [
		'type' => 'object',
		'required' => ['menu', 'item'],
		'properties' => [
			'menu' => ['type' => 'string'],
			'item' => ['type' => 'integer', 'minimum' => 1],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->removeMenuItem($input['menu'], $input['item']);
	},
];
