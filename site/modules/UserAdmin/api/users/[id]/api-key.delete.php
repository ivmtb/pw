<?php

namespace ProcessWire;

/**
 * Revoke a user's API key
 *
 * Removes the user's personal API key: apps and scripts using it stop working at once.
 * Requires user-admin and edit access to the user.
 */

// site/modules/UserAdmin/api/users/[id]/api-key.delete.php → DELETE /api/user-admin/users/{id}/api-key/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$target = $users->get('include=all, id=' . (int) $params['id']);
if (!$target instanceof User || !$apiModule->viewable($target)) throw new ApiRouterException('User not found', 404);
if (!$apiModule->editable($target)) throw new ApiRouterException('You may not manage this user', 403);

/** @var Auth $auth */
$auth = $modules->get('Auth');
if ($auth->hasApiKey($target)) $auth->revokeApiKey($target);

return ['revoked' => true];
