<?php

namespace ProcessWire;

/**
 * Start an authorization
 *
 * OAuth 2.1 authorization endpoint (code flow, PKCE S256 required, resource = the MCP server's
 * URL). Redirects the browser to the consent screen in the app that serves that server (Office
 * for /api/mcp/, the CMS app for a website), or back to the client with an error.
 */

// site/modules/Oauth/api/authorize.get.php → GET /api/oauth/authorize/

/** @var Oauth $apiModule */
try {
	$url = $apiModule->authorize($input->get->getArray());
} catch (OAuthException $e) {
	// The redirect URI isn't trusted (unknown client or URI): show the error, don't redirect
	return $apiRouter->json($e->toArray(), $e->status);
}
header('Location: ' . $url, true, 302);
return '';
