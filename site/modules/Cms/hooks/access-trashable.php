<?php

namespace ProcessWire;

/**
 * Hook: cms/access-trashable
 *
 * After Page::trashable(): false for CMS users (website-admin, website-editor) on pages of a
 * website not in their "websites" field, and for website-editors on the website page
 * itself. Only narrows ProcessWire's answer (Cms::denies()), never widens it.
 */

return [
	'hook' => 'Page::trashable',
	'handler' => function (HookEvent $event) {
		if (!$event->return) return;
		/** @var Cms $cms */
		$cms = $event->wire()->modules->get('Cms');
		if ($cms->denies($event->object)) $event->return = false;
	},
];
