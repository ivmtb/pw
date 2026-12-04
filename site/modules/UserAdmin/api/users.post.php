<?php

namespace ProcessWire;

/**
 * Create a user
 *
 * `email` and `password` are required; `name` (the login name) is made from the email when
 * left out. `roles` may only name roles from GET /api/user-admin/roles/. Requires user-admin.
 */

// site/modules/UserAdmin/api/users.post.php → POST /api/user-admin/users/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$data = $modules->get('Validation')->validate($body, $apiModule->rules(true));
$created = $apiModule->create($data);

$apiRouter->json($apiModule->toArray($created, true), 201);
