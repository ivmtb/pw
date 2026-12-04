<?php

namespace ProcessWire;

/**
 * Hook: oauth/well-known-protected-resource
 *
 * GET /.well-known/oauth-protected-resource/{MCP server path}: protected resource metadata
 * (RFC 9728) of /api/mcp/ or a website's /api/cms/mcp/{site}/. Other paths: 404.
 */

return [
	'hook' => '/.well-known/oauth-protected-resource/(resource:.+?)/?',
	'type' => 'method',
	'handler' => function (HookEvent $event) {
		/** @var Oauth $oauth */
		$oauth = $event->wire()->modules->get('Oauth');
		$meta = $oauth->resourceMetadata('/' . trim((string) $event->arguments('resource'), '/') . '/');
		if (!$meta) return false; // 404
		header('Access-Control-Allow-Origin: *');
		return $meta;
	},
];
