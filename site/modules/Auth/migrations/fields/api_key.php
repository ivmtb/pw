<?php

namespace ProcessWire;

/**
 * Field api_key
 *
 * SHA-256 hash of the user's personal API key (the key itself is never stored). Added to
 * the user template(s) in ../afterData.php. In the admin, the user edit screen replaces this
 * field with "Generate / Revoke" controls (Auth::hookApiKeyForm) and shows a new key once.
 */
return [
	'type' => 'text',
	'label' => 'API key',
	'description' => 'Personal API key for MCP clients and scripts. Requests with this key act as this user.',
	'maxlength' => 64,
	'pattern' => '^[a-f0-9]{64}$',
	'flags' => 0,
	'renamedFrom' => 'auth_api_key',
];
