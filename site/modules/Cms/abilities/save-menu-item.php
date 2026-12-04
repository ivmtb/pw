<?php

namespace ProcessWire;

/**
 * Ability: cms/save-menu-item (MCP tool "save_menu_item" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Add or change a menu item',
	'description' => 'Without "item": add a menu item (title and page or url required), at the top level or under "parent" (a menu item id). With "item": change that item; only the given values change. Link to a page of the website ("page": URL or ID) or another address ("url"). Returns the whole menu.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => false],
	'mcp' => ['server' => 'cms', 'name' => 'save_menu_item'],
	'input' => [
		'type' => 'object',
		'required' => ['menu'],
		'properties' => [
			'menu' => ['type' => 'string'],
			'item' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Menu item to change; leave out to add one'],
			'parent' => ['type' => 'integer', 'minimum' => 1, 'description' => 'New items: the menu item they go under (a submenu). Default: top level'],
			'title' => ['type' => 'string', 'minLength' => 1, 'description' => 'Label'],
			'page' => ['type' => ['integer', 'string'], 'description' => 'A page of this website (URL or ID) to link to'],
			'url' => ['type' => 'string', 'description' => 'Another address (https://…), instead of page'],
			'newTab' => ['type' => 'boolean'],
			'published' => ['type' => 'boolean', 'description' => 'Default true for new items'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->saveMenuItem($input);
	},
];
