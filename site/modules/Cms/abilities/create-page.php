<?php

namespace ProcessWire;

/**
 * Ability: cms/create-page (MCP tool "create_page" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Create a page',
	'description' => 'Create a page with one of the website\'s page templates, under another page (parent) or at the top level. Field values go in "fields" (see describe_template). Saved as a draft unless "published" is true.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => false],
	'mcp' => ['server' => 'cms', 'name' => 'create_page'],
	'input' => [
		'type' => 'object',
		'required' => ['template', 'title'],
		'properties' => [
			'template' => ['type' => 'string', 'description' => 'A page template from get_website'],
			'title' => ['type' => 'string', 'minLength' => 1, 'description' => 'Page title'],
			'parent' => ['type' => ['integer', 'string'], 'description' => 'Parent page URL or ID. Default: top level ("/")'],
			'name' => ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9_.-]*$', 'description' => 'URL segment (slug). Default: from the title'],
			'published' => ['type' => 'boolean', 'description' => 'Publish right away. Default false (draft)'],
			'hidden' => ['type' => 'boolean', 'description' => 'Online but left out of menus and lists'],
			'fields' => ['type' => 'object', 'description' => 'Field values by name, as describe_template lists them'],
			'position' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Place among its siblings (0 = first). Default: last'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->createPage($input);
	},
];
