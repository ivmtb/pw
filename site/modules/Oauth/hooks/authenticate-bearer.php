<?php

namespace ProcessWire;

/**
 * Hook: oauth/authenticate-bearer
 *
 * After Auth::authenticateBearer(): OAuth access tokens (pwo_…) authenticate as the user who
 * approved them, on their own MCP server only (Oauth::authenticate()).
 */

return [
	'hook' => 'Auth::authenticateBearer',
	'handler' => function (HookEvent $event) {
		if ($event->return !== null) return;
		/** @var Oauth $oauth */
		$oauth = $event->wire()->modules->get('Oauth');
		$event->return = $oauth->authenticate((string) $event->arguments(0));
	},
];
