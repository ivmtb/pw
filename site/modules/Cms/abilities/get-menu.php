<?php

namespace ProcessWire;

/**
 * Ability: cms/get-menu (MCP tool "get_menu" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Get a menu',
	'description' => "A menu as a tree: each item's id, title, link (a page with its URL, or an address), new tab, published and children (submenu).",
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'get_menu'],
	'input' => [
		'type' => 'object',
		'required' => ['menu'],
		'properties' => [
			'menu' => ['type' => 'string', 'description' => 'Menu name from get_website'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->getMenu($input['menu']);
	},
];
