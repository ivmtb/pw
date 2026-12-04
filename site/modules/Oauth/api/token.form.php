<?php

namespace ProcessWire;

/**
 * Get tokens
 *
 * OAuth 2.1 token endpoint (application/x-www-form-urlencoded): grant_type=authorization_code
 * (code, redirect_uri, client_id, code_verifier, resource) or grant_type=refresh_token
 * (refresh_token, client_id). The sender is verified by the code and PKCE verifier, or by the
 * refresh token. Refresh tokens rotate: each use returns a new pair.
 */

// site/modules/Oauth/api/token.form.php → POST /api/oauth/token/

/** @var Oauth $apiModule */
header('Cache-Control: no-store');
try {
	return $apiModule->token($body);
} catch (OAuthException $e) {
	return $apiRouter->json($e->toArray(), $e->status);
}
