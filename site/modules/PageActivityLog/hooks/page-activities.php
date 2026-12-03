<?php

namespace ProcessWire;

/**
 * Hook: page-activity-log/page-activities
 *
 * Adds Page::activities(int $limit = 25, int $start = 0): PageArray, the page's activity
 * log entries, newest first. No access check.
 *
 *   foreach ($order->activities() as $entry) echo $entry->pageactivitylog_message;
 */

return [
	'hook' => 'Page::activities',
	'type' => 'method',
	'handler' => function (HookEvent $event) {
		/** @var PageActivityLog $log */
		$log = $event->wire()->modules->get('PageActivityLog');
		$limit = $event->arguments(0) === null ? PageActivityLog::defaultLimit : (int) $event->arguments(0);
		$event->return = $log->find($event->object, $limit, (int) $event->arguments(1));
	},
];
