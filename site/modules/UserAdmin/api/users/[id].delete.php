<?php

namespace ProcessWire;

/**
 * Delete a user
 *
 * Deletes the user for good (users have no trash). Pages they created stay. Deactivating
 * (PATCH active: false) keeps the user and their history. Nobody deletes themselves.
 * Requires user-admin and edit access to the user.
 */

// site/modules/UserAdmin/api/users/[id].delete.php → DELETE /api/user-admin/users/{id}/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$target = $users->get('include=all, id=' . (int) $params['id']);
if (!$target instanceof User || !$apiModule->viewable($target)) throw new ApiRouterException('User not found', 404);
if (!$apiModule->deleteable($target)) throw new ApiRouterException('You may not delete this user', 403);

$id = $target->id;
$apiModule->delete($target);

return ['success' => true, 'id' => $id];
