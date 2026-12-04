<?php

namespace ProcessWire;

/**
 * Ability: cms/get-website (MCP tool "get_website" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Get the website',
	'description' => 'The website you manage: name, languages, page templates (for create_page), collections (with their item template and number of items), menus and settings. Call this first.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'get_website'],
	'input' => [
		'type' => 'object',
		'properties' => (object) [],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->website();
	},
];
