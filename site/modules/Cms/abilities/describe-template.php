<?php

namespace ProcessWire;

/**
 * Ability: cms/describe-template (MCP tool "describe_template" on a website's MCP server)
 *
 * Runs only through POST /api/cms/mcp/{site}/ (Cms::mcpTools() knows the website); see
 * classes/McpTools.php.
 */
return [
	'label' => 'Describe a template',
	'description' => "The fields of a page, item or menu item template: each field's input schema (type, options, limits, how to add images by URL) and which fields a new page needs. Call it before create_page, update_page, create_item or update_item.",
	'permission' => 'cms-mcp-use',
	'annotations' => ['readOnly' => true, 'idempotent' => true],
	'mcp' => ['server' => 'cms', 'name' => 'describe_template'],
	'input' => [
		'type' => 'object',
		'required' => ['template'],
		'properties' => [
			'template' => ['type' => 'string', 'description' => 'Template name from get_website (page templates, collection item templates, or website_menu_item)'],
		],
		'additionalProperties' => false,
	],
	'execute' => function (array $input) {
		/** @var Cms $cms */
		$cms = wire()->modules->get('Cms');
		$tools = $cms->mcpTools();
		return $tools->describeTemplate($input['template']);
	},
];
