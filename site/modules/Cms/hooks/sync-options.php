<?php

namespace ProcessWire;

/**
 * Hook: cms/sync-options
 *
 * Keeps the options of website_languages (installed languages) and page_templates /
 * item_template (website_* templates) in sync when a template or a language is saved or
 * deleted, e.g. a new website_* template made in the admin. Cms::syncOptions() writes only
 * when something changed.
 */

return [
	'hook' => [
		'Templates::saved',
		'Templates::deleted',
		'Pages::saved(template=language)',
		'Pages::deleted(template=language)',
	],
	'handler' => function (HookEvent $event) {
		/** @var Cms $cms */
		$cms = $event->wire()->modules->get('Cms');
		$cms->syncOptions();
	},
];
