<?php

namespace ProcessWire;

/**
 * Run an ability
 *
 * Runs the ability as the current user with the JSON body as input and returns
 * { result }. Errors: { success: false, error, message, errors? } with 401, 403, 404,
 * 422 (invalid input, errors keyed by input path) or 500.
 */

// site/modules/Abilities/api/[namespace]/[name]/run.post.php → POST /api/abilities/{namespace}/{name}/run/

use Abilities\AbilityException;

/** @var Abilities $apiModule */
try {
	$result = $apiModule->run("$params[namespace]/$params[name]", $body, 'rest');
} catch (AbilityException $e) {
	$apiRouter->json(['success' => false] + $e->toArray(), $e->status);
	return;
}

return ['result' => $result];
