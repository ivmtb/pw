<?php

namespace ProcessWire;

/**
 * Ability: cms/create-item (MCP tool "create_item" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Create a collection item',
	'description' => 'Add an item to a collection with the collection\'s item template. Field values go in "fields" (see describe_template). Saved as a draft unless "published" is true.',
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => false],
	'mcp' => ['server' => 'cms', 'name' => 'create_item'],
	'input' => [
		'type' => 'object',
		'required' => ['collection', 'title'],
		'properties' => [
			'collection' => ['type' => 'string'],
			'title' => ['type' => 'string', 'minLength' => 1],
			'name' => ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9_.-]*$', 'description' => 'URL segment (slug). Default: from the title'],
			'published' => ['type' => 'boolean', 'description' => 'Default false (draft)'],
			'hidden' => ['type' => 'boolean'],
			'fields' => ['type' => 'object', 'description' => 'Field values by name, as describe_template lists them'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->createItem($input);
	},
];
