<?php

namespace ProcessWire;

/**
 * Ability: cms/trash-page (MCP tool "trash_page" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Trash a page',
	'description' => 'Move a page (and the pages under it) to the trash. It can be restored in the ProcessWire admin.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'trash_page'],
	'input' => [
		'type' => 'object',
		'required' => ['page'],
		'properties' => [
			'page' => ['type' => ['integer', 'string'], 'description' => 'Page URL or ID'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->trashPage($input['page']);
	},
];
