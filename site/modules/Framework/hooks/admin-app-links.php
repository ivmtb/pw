<?php

namespace ProcessWire;

/**
 * Hook: framework/admin-app-links
 *
 * Adds Office, App (PWA) and CMS to the ProcessWire admin's user menu, above Profile, when
 * their URLs are set (module settings or OFFICE_URL / APP_URL / CMS_URL in .env). They open in a new tab.
 */

return [
	'hook' => 'AdminThemeFramework::getUserNavArray',
	'handler' => function (HookEvent $event) {
		/** @var Framework $framework */
		$framework = $event->wire()->modules->get('Framework');
		$links = [];
		if ($url = $framework->officeUrl()) {
			$links[] = ['url' => $url, 'title' => __('Office'), 'target' => '_blank', 'icon' => 'briefcase'];
		}
		if ($url = $framework->appUrl()) {
			$links[] = ['url' => $url, 'title' => __('App'), 'target' => '_blank', 'icon' => 'mobile'];
		}
		if ($url = $framework->cmsUrl()) {
			$links[] = ['url' => $url, 'title' => __('CMS'), 'target' => '_blank', 'icon' => 'globe'];
		}
		if ($links) $event->return = array_merge($links, $event->return);
	},
];
