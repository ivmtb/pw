<?php

namespace ProcessWire;

/**
 * OpenAPI details for this module's endpoints, keyed by file path relative to api/
 * (without .php and method suffix). Summary and description come from each file's
 * docblock. See site/modules/ApiRouter/README.md → "Metadata reference".
 */
return [
	'office' => [
		'get' => [
			'auth' => true,
			'responses' => [
				200 => [
					'siteName' => 'string',
					'logo' => 'string', // absolute URL or null
					'settings' => 'object', // {pageId: integer, template: string} or null
					'theme' => 'object', // {accent: string|null}: the project's accent color (#rrggbb), null = default
					'access' => 'object', // {office: boolean, cms: boolean}: apps the user may use (office-use, cms-use)
					'mcp' => 'object', // {url: string|null (with mcp-use), oauth: boolean}: the application's MCP server
					'links' => 'object', // {admin, profile, app, office, cms}: string|null each
				],
			],
		],
	],
];
