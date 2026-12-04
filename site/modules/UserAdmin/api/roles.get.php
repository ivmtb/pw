<?php

namespace ProcessWire;

/**
 * Roles for a new user
 *
 * The roles the current user may give to a new user (never guest or superuser). For an
 * existing user, GET /api/user-admin/users/{id}/ returns `assignableRoles`. Requires user-admin.
 */

// site/modules/UserAdmin/api/roles.get.php → GET /api/user-admin/roles/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

return ['items' => array_keys($apiModule->assignableRoles())];
