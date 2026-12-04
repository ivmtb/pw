<?php

namespace ProcessWire;

/**
 * Ability: cms/update-page (MCP tool "update_page" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Update a page',
	'description' => "Change a page: title, URL name, published, hidden, template or field values (only the given ones change). Changing the template deletes values of fields the new template doesn't have.",
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'update_page'],
	'input' => [
		'type' => 'object',
		'required' => ['page'],
		'properties' => [
			'page' => ['type' => ['integer', 'string'], 'description' => 'Page URL or ID'],
			'title' => ['type' => 'string', 'minLength' => 1],
			'name' => ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9_.-]*$', 'description' => 'URL segment (slug)'],
			'published' => ['type' => 'boolean'],
			'hidden' => ['type' => 'boolean'],
			'template' => ['type' => 'string', 'description' => 'Another page template of the website'],
			'fields' => ['type' => 'object', 'description' => 'Field values by name, as describe_template lists them'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->updatePage($input);
	},
];
