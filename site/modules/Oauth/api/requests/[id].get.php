<?php

namespace ProcessWire;

/**
 * Get an authorization request
 *
 * For the consent screen (login required): which app asks, for which MCP server, as which
 * user, and whether that user may approve (the server's permission).
 */

// site/modules/Oauth/api/requests/[id].get.php → GET /api/oauth/requests/{id}/

$apiRouter->requireLogin();
/** @var Oauth $apiModule */
try {
	return $apiModule->request($params['id']);
} catch (OAuthException $e) {
	return $apiRouter->json($e->toArray() + ['success' => false, 'message' => $e->getMessage()], $e->status);
}
