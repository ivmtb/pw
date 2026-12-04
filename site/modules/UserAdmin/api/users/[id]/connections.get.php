<?php

namespace ProcessWire;

/**
 * A user's connected apps
 *
 * The AI apps they connected with OAuth (Oauth module; `oauth: false` when it isn't
 * installed) and whether they have a personal API key. Requires user-admin and edit access
 * to the user.
 */

// site/modules/UserAdmin/api/users/[id]/connections.get.php → GET /api/user-admin/users/{id}/connections/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$target = $users->get('include=all, id=' . (int) $params['id']);
if (!$target instanceof User || !$apiModule->viewable($target)) throw new ApiRouterException('User not found', 404);
if (!$apiModule->editable($target)) throw new ApiRouterException('You may not manage this user', 403);

return $apiModule->connections($target);
