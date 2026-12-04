<?php

namespace ProcessWire;

/**
 * Hook: oauth/well-known-authorization-server
 *
 * GET /.well-known/oauth-authorization-server: authorization server metadata (RFC 8414).
 * Needs the P3 .htaccess exception for /.well-known (section 5A).
 */

return [
	'hook' => '/.well-known/oauth-authorization-server',
	'type' => 'method',
	'handler' => function (HookEvent $event) {
		header('Access-Control-Allow-Origin: *');
		header('Cache-Control: public, max-age=3600');
		/** @var Oauth $oauth */
		$oauth = $event->wire()->modules->get('Oauth');
		return $oauth->serverMetadata();
	},
];
