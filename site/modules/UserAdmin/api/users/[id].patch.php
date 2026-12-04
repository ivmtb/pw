<?php

namespace ProcessWire;

/**
 * Change a user
 *
 * Changes only the keys sent. `roles` replaces the roles the current user may give (others
 * stay); `active: false` stops the user from logging in and ends their sessions and API keys;
 * `password` sets a new one. Nobody changes their own roles, status or password here.
 * Requires user-admin and edit access to the user.
 */

// site/modules/UserAdmin/api/users/[id].patch.php → PATCH /api/user-admin/users/{id}/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$target = $users->get('include=all, id=' . (int) $params['id']);
if (!$target instanceof User || !$apiModule->viewable($target)) throw new ApiRouterException('User not found', 404);
if (!$apiModule->editable($target)) throw new ApiRouterException('You may not change this user', 403);

$data = $modules->get('Validation')->validate($body, $apiModule->rules(false, $target));
$saved = $apiModule->update($target, $data);

return $apiModule->toArray($saved, true);
