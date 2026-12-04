<?php

namespace ProcessWire;

/**
 * Ability: cms/list-pages (MCP tool "list_pages" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'List pages',
	'description' => 'All pages of the website in tree order: id, title, URL, template, parent, depth, published, hidden. The home page ("/") comes first.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'list_pages'],
	'input' => [
		'type' => 'object',
		'properties' => (object) [],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->listPages();
	},
];
