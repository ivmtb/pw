<?php

namespace ProcessWire;

/**
 * Hook: page-activity-log/page-add-activity
 *
 * Adds Page::addActivity(string $message): Page, which adds an entry to the page's
 * activity log as the current user and returns it. No access check: use it from code
 * that already decided the entry should be written.
 *
 *   $order->addActivity("Invoice $number sent to $email");
 */

return [
	'hook' => 'Page::addActivity',
	'type' => 'method',
	'handler' => function (HookEvent $event) {
		/** @var PageActivityLog $log */
		$log = $event->wire()->modules->get('PageActivityLog');
		$event->return = $log->add($event->object, (string) $event->arguments(0));
	},
];
