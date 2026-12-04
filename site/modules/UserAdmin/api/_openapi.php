<?php

namespace ProcessWire;

/**
 * OpenAPI details for this module's endpoints, keyed by file path relative to api/
 * (without .php and method suffix). Summary and description come from each file's
 * docblock. See site/modules/ApiRouter/README.md → "Metadata reference".
 */

// One user, as returned by UserAdmin::toArray()
$user = [
	'id' => 'integer',
	'name' => 'string', // login name
	'email' => 'string',
	'fields' => ['first_name' => 'string', 'last_name' => 'string', 'phone' => 'string'], // profile fields the user template has
	'active' => 'boolean', // false = unpublished: can't log in
	'roles' => 'array', // role names, without guest
	'created' => 'string', // ISO 8601
	'modified' => 'string', // ISO 8601
	'isSelf' => 'boolean', // the current user
	'access' => ['edit' => 'boolean', 'roles' => 'boolean', 'delete' => 'boolean'],
];

$body = [
	'email' => 'string',
	'name' => 'string',
	'first_name' => 'string',
	'last_name' => 'string',
	'phone' => 'string',
	'password' => 'string', // min. 8 characters with a letter and a digit
	'roles' => 'array', // role names
	'active' => 'boolean',
];

$errors = ['success' => 'boolean', 'message' => 'string', 'errors' => 'object'];

return [
	'users' => [
		'get' => [
			'parameters' => [
				'q' => 'string',
				'role' => 'string',
				'status' => 'string', // all (default), active, inactive
				'sort' => 'string', // name, email, first_name, last_name, created, modified; "-" = descending
				'start' => 'integer',
				'limit' => 'integer', // 1–100, default 20
			],
			'responses' => [
				200 => ['items' => 'array', 'total' => 'integer', 'start' => 'integer', 'limit' => 'integer'],
			],
		],
		'post' => [
			'requestBody' => $body,
			'responses' => [
				201 => $user + ['assignableRoles' => 'array'],
				422 => $errors,
			],
		],
	],
	'users/[id]' => [
		'pathParameters' => ['id' => 'integer'],
		'get' => [
			'responses' => [200 => $user + ['assignableRoles' => 'array']],
		],
		'patch' => [
			'requestBody' => $body,
			'responses' => [
				200 => $user + ['assignableRoles' => 'array'],
				422 => $errors,
			],
		],
		'delete' => [
			'responses' => [200 => ['success' => 'boolean', 'id' => 'integer']],
		],
	],
	'users/[id]/connections' => [
		'pathParameters' => ['id' => 'integer'],
		'get' => [
			'responses' => [200 => [
				'oauth' => 'boolean', // Oauth module installed
				'apps' => 'array', // [{ id, app, appUri, server, serverId, user, connected, lastUsed }] (Oauth::connections())
				'apiKey' => ['available' => 'boolean', 'active' => 'boolean'],
			]],
		],
	],
	'users/[id]/connections/[connection]' => [
		'pathParameters' => ['id' => 'integer', 'connection' => 'integer'],
		'delete' => ['responses' => [200 => ['disconnected' => 'boolean']]],
	],
	'users/[id]/api-key' => [
		'pathParameters' => ['id' => 'integer'],
		'post' => ['responses' => [201 => ['key' => 'string'], 409 => $errors]],
		'delete' => ['responses' => [200 => ['revoked' => 'boolean']]],
	],
	'roles' => [
		'get' => [
			'responses' => [200 => ['items' => 'array']],
		],
	],
];
