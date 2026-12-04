<?php

namespace ProcessWire;

/**
 * Generate a user's API key
 *
 * Creates a new personal API key for the user (for AI apps and scripts that can't use OAuth)
 * and replaces their previous one. The key is returned once and can't be shown again.
 * Requires user-admin and edit access to the user.
 */

// site/modules/UserAdmin/api/users/[id]/api-key.post.php → POST /api/user-admin/users/{id}/api-key/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$target = $users->get('include=all, id=' . (int) $params['id']);
if (!$target instanceof User || !$apiModule->viewable($target)) throw new ApiRouterException('User not found', 404);
if (!$apiModule->editable($target)) throw new ApiRouterException('You may not manage this user', 403);
if (!$apiModule->connections($target)['apiKey']['available']) throw new ApiRouterException('API keys are not set up for users', 409);

/** @var Auth $auth */
$auth = $modules->get('Auth');
$apiRouter->json(['key' => $auth->generateApiKey($target)], 201);
