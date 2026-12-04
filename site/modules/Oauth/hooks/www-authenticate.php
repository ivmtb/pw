<?php

namespace ProcessWire;

/**
 * Hook: oauth/www-authenticate
 *
 * After Auth::wwwAuthenticate(): on an MCP server's URL, 401 responses name its protected
 * resource metadata (RFC 9728), so MCP clients find the authorization server and start OAuth.
 */

return [
	'hook' => 'Auth::wwwAuthenticate',
	'handler' => function (HookEvent $event) {
		/** @var Oauth $oauth */
		$oauth = $event->wire()->modules->get('Oauth');
		$server = $oauth->serverAt($oauth->requestPath());
		if (!$server) return;
		$meta = 'resource_metadata="' . $oauth->issuer() . '/.well-known/oauth-protected-resource' . $server['path'] . '", scope="' . Oauth::scope . '"';
		$value = (string) $event->return;
		$event->return = $value === 'Bearer' ? "Bearer $meta" : "$value, $meta";
	},
];
