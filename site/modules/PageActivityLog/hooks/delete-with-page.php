<?php

namespace ProcessWire;

/**
 * Hook: page-activity-log/delete-with-page
 *
 * Deleting a page that has no children except its activity entries also deletes the
 * entries, so a non-recursive delete (e.g. JsonApi DELETE ?permanent=1) isn't blocked
 * by them. Pages with other children still need a recursive delete, as before.
 * Trashing needs nothing: entries move to the trash with their page.
 */

return [
	'hook' => 'Pages::delete',
	'type' => 'before',
	'handler' => function (HookEvent $event) {
		/** @var Page $page */
		$page = $event->arguments(0);
		if (!$page->id || !$page->numChildren || $page->template->name === PageActivityLog::template_entry) return;
		$recursive = $event->arguments(1);
		if (is_array($recursive)) $recursive = $recursive['recursive'] ?? false;
		if ($recursive === true) return;

		$pages = $event->wire()->pages;
		$other = $pages->count("parent_id=$page->id, template!=" . PageActivityLog::template_entry . ', include=all, check_access=0');
		if ($other > 0) return;

		/** @var PageActivityLog $log */
		$log = $event->wire()->modules->get('PageActivityLog');
		if ($log->deleteAll($page)) $page->setQuietly('numChildren', 0);
	},
];
