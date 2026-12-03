<?php

namespace ProcessWire;

/**
 * Activity log of a page
 *
 * Entries of page {id}, newest first, with `limit` (1–100, default 25) and `start` for
 * pagination. Requires the pageactivitylog_view permission and view access to the page.
 */

// site/modules/PageActivityLog/api/[id].get.php → GET /api/page-activity-log/{id}/

/** @var PageActivityLog $apiModule */
$apiRouter->requirePermission(PageActivityLog::permission_view);

$page = $pages->get((int) $params['id']);
if (!$apiModule->canHaveLog($page) || !$page->viewable(false)) throw new ApiRouterException('Page not found', 404);

$query = $modules->get('Validation')->validate($input->get->getArray(), [
	'limit' => 'default:' . PageActivityLog::defaultLimit . '|integer|min:1|max:' . PageActivityLog::maxLimit,
	'start' => 'default:0|integer|min:0',
]);

$entries = $apiModule->find($page, $query['limit'], $query['start']);

return [
	'items' => array_map([$apiModule, 'entryToArray'], $entries->getArray()),
	'total' => $entries->getTotal(),
	'start' => $query['start'],
	'limit' => $query['limit'],
];
