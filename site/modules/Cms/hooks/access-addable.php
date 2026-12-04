<?php

namespace ProcessWire;

/**
 * Hook: cms/access-addable
 *
 * After Page::addable($template): false for CMS users on websites not in their "websites"
 * field, and for any user when the template breaks the website structure
 * (Cms::allowsChild()): collections take their item template only, "pages" the website's
 * page templates, menus menu items. Only narrows ProcessWire's answer, never widens it.
 */

return [
	'hook' => 'Page::addable',
	'handler' => function (HookEvent $event) {
		if (!$event->return) return;
		/** @var Cms $cms */
		$cms = $event->wire()->modules->get('Cms');
		/** @var Page $parent */
		$parent = $event->object;
		if ($cms->denies($parent)) {
			$event->return = false;
			return;
		}
		$arg = $event->arguments(0);
		$template = match (true) {
			$arg instanceof Template => $arg,
			$arg instanceof Page => $arg->template,
			is_string($arg) || is_int($arg) => $event->wire()->templates->get($arg),
			default => null,
		};
		if ($template instanceof Template && $cms->allowsChild($parent, $template) === false) {
			$event->return = false;
		}
	},
];
