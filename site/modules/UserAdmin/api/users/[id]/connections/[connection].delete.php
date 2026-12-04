<?php

namespace ProcessWire;

/**
 * Disconnect a user's app
 *
 * Revokes one of the user's OAuth connections: the app must be approved again to connect.
 * Requires user-admin and edit access to the user.
 */

// site/modules/UserAdmin/api/users/[id]/connections/[connection].delete.php → DELETE /api/user-admin/users/{id}/connections/{connection}/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$target = $users->get('include=all, id=' . (int) $params['id']);
if (!$target instanceof User || !$apiModule->viewable($target)) throw new ApiRouterException('User not found', 404);
if (!$apiModule->editable($target)) throw new ApiRouterException('You may not manage this user', 403);
if (!$apiModule->disconnect($target, (int) $params['connection'])) throw new ApiRouterException('Connection not found', 404);

return ['disconnected' => true];
