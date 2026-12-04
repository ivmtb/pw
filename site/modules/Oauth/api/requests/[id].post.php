<?php

namespace ProcessWire;

/**
 * Approve or deny an authorization request
 *
 * From the consent screen (login and CSRF token required). Body: {"approve": true|false}.
 * Returns {"redirect": url}: the browser goes back to the app with a code or an error.
 */

// site/modules/Oauth/api/requests/[id].post.php → POST /api/oauth/requests/{id}/

$apiRouter->requireLogin();
$data = $modules->get('Validation')->validate($body, ['approve' => 'required|boolean']);
/** @var Oauth $apiModule */
try {
	return ['redirect' => $apiModule->decide($params['id'], (bool) $data['approve'])];
} catch (OAuthException $e) {
	return $apiRouter->json($e->toArray() + ['success' => false, 'message' => $e->getMessage()], $e->status);
}
