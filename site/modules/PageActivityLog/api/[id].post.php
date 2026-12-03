<?php

namespace ProcessWire;

/**
 * Add a note to the activity log of a page
 *
 * Adds `message` as a new entry of page {id}, written by the current user. Requires the
 * pageactivitylog_add permission and view access to the page. Entries can't be edited
 * or deleted afterwards.
 */

// site/modules/PageActivityLog/api/[id].post.php → POST /api/page-activity-log/{id}/

/** @var PageActivityLog $apiModule */
$apiRouter->requirePermission(PageActivityLog::permission_add);

$page = $pages->get((int) $params['id']);
if (!$apiModule->canHaveLog($page) || !$page->viewable(false)) throw new ApiRouterException('Page not found', 404);

$data = $modules->get('Validation')->validate($body, [
	'message' => 'required|string|max:5000',
]);

$entry = $apiModule->add($page, $data['message']);

$apiRouter->json($apiModule->entryToArray($entry), 201);
