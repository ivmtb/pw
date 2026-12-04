<?php

namespace ProcessWire;

/**
 * Get a user
 *
 * The user with `assignableRoles`: the roles the current user may give to or take from them.
 * Requires user-admin; superusers are found only by superusers.
 */

// site/modules/UserAdmin/api/users/[id].get.php → GET /api/user-admin/users/{id}/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$target = $users->get('include=all, id=' . (int) $params['id']);
if (!$target instanceof User || !$apiModule->viewable($target)) throw new ApiRouterException('User not found', 404);

return $apiModule->toArray($target, true);
