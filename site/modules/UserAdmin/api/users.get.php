<?php

namespace ProcessWire;

/**
 * List users
 *
 * Users the current user may see (not guest, superusers only for superusers), with their
 * roles, status and what the current user may do with each. Search `q` matches the user
 * name, email, first and last name. Requires user-admin.
 */

// site/modules/UserAdmin/api/users.get.php → GET /api/user-admin/users/

/** @var UserAdmin $apiModule */
$apiRouter->requirePermission(UserAdmin::permission);

$query = $modules->get('Validation')->validate($input->get->getArray(), [
	'q' => 'nullable|string|max:100',
	'role' => 'nullable|string|max:128',
	'status' => 'default:all|in:all,active,inactive',
	'sort' => 'default:name|string|max:20',
	'start' => 'default:0|integer|min:0',
	'limit' => 'default:20|integer|min:1|max:100',
]);

return $apiModule->find($query);
