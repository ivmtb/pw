<?php

namespace ProcessWire;

/**
 * Delete an activity entry
 *
 * Deletes entry {entry} of page {id} permanently (not to the trash). Superusers only:
 * everyone else gets 403, so a record's log can't be changed by the people it is about.
 */

// site/modules/PageActivityLog/api/[id]/[entry].delete.php → DELETE /api/page-activity-log/{id}/{entry}/

/** @var PageActivityLog $apiModule */
$apiRouter->requireLogin();
if (!$user->isSuperuser()) throw new ApiRouterException('Only superusers can delete activity entries', 403);

$page = $pages->get((int) $params['id']);
$entry = $apiModule->getEntry($page, (int) $params['entry']);
if (!$entry->id) throw new ApiRouterException('Entry not found', 404);

$apiModule->deleteEntry($entry);

return ['success' => true, 'id' => (int) $params['entry']];
