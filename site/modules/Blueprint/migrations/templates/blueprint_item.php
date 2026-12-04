<?php

namespace ProcessWire;

/**
 * Template blueprint_item
 *
 * Child of blueprint_items. parentTemplates/childTemplates may point at each other:
 * config migrations create all templates first and apply these settings in a second pass.
 * Template access (roles) is set in ../afterData.php.
 *
 * "mcp" opts the template in to MCP content tools (Mcp module): one typed tool per listed
 * operation (find_blueprint_item, get_blueprint_item, …). Roles and template access still
 * decide who can use them. Leave it out to keep a template away from MCP clients.
 */
return [
	'label' => 'Blueprint item',
	'icon' => 'file-text-o',
	'fields' => [
		'title',
		// shared site field (site/RockMigrations/fields/summary.php); the description is set for
		// this template only (field context): label, description, notes, required, columnWidth…
		'summary' => ['description' => 'Short plain-text summary shown in lists.'],
	],
	'parentTemplates' => [
		'blueprint_items',
	],
	'noChildren' => 1,
	'mcp' => ['find', 'get', 'create', 'update', 'trash'],
	'mcpDescription' => 'Example items of the Blueprint reference module',
];
