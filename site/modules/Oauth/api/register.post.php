<?php

namespace ProcessWire;

/**
 * Register an OAuth client
 *
 * Dynamic client registration (RFC 7591) for MCP clients such as Claude.ai or ChatGPT. Public
 * clients only (PKCE, no secret): token_endpoint_auth_method "none". Redirect URIs must be
 * https, or http on localhost. Returns the client_id.
 */

// site/modules/Oauth/api/register.post.php → POST /api/oauth/register/

/** @var Oauth $apiModule */
try {
	$apiRouter->json($apiModule->registerClient($body), 201);
} catch (OAuthException $e) {
	$apiRouter->json($e->toArray(), $e->status);
}
