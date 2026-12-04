<?php

namespace ProcessWire;

/**
 * Ability: cms/move-page (MCP tool "move_page" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Move a page',
	'description' => 'Move a page under another page (or to the top level with parent "/") and/or to a place among its siblings.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'move_page'],
	'input' => [
		'type' => 'object',
		'required' => ['page'],
		'properties' => [
			'page' => ['type' => ['integer', 'string'], 'description' => 'Page URL or ID'],
			'parent' => ['type' => ['integer', 'string'], 'description' => 'New parent page URL or ID, "/" for the top level. Default: stay under the same parent'],
			'position' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Place among the new siblings (0 = first). Default: last'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->movePage($input);
	},
];
