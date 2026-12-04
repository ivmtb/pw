<?php

namespace ProcessWire;

/**
 * Hook: cms/access-moveable
 *
 * After Page::moveable($parent): false for CMS users on pages of a website not in their
 * "websites" field (the page and, when given, the new parent), and for any user when the
 * new parent doesn't take the page's template (Cms::allowsChild()). Only narrows
 * ProcessWire's answer, never widens it.
 */

return [
	'hook' => 'Page::moveable',
	'handler' => function (HookEvent $event) {
		if (!$event->return) return;
		/** @var Cms $cms */
		$cms = $event->wire()->modules->get('Cms');
		/** @var Page $page */
		$page = $event->object;
		$parent = $event->arguments(0);
		if ($cms->denies($page)) {
			$event->return = false;
		} else if ($parent instanceof Page && $parent->id && $parent->id !== $page->parent_id) {
			if ($cms->denies($parent) || $cms->allowsChild($parent, $page->template) === false) $event->return = false;
		}
	},
];
