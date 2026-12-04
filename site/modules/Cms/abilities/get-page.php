<?php

namespace ProcessWire;

/**
 * Ability: cms/get-page (MCP tool "get_page" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Get a page',
	'description' => 'One page with its field values, by URL ("/about/team/") or ID.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'get_page'],
	'input' => [
		'type' => 'object',
		'required' => ['page'],
		'properties' => [
			'page' => ['type' => ['integer', 'string'], 'description' => 'Page URL ("/", "/about/") or ID'],
			'fields' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only these fields (default: all)'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->getPage($input['page'], $input['fields'] ?? null);
	},
];
