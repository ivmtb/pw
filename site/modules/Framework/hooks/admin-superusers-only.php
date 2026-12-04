<?php

namespace ProcessWire;

/**
 * Hook: framework/admin-superusers-only
 *
 * The ProcessWire admin is for developers: only superusers may use it. Everyone else (the
 * administrator role included) works in Office, the CMS or the App. A logged-in non-superuser
 * who opens the admin is sent to Office (OFFICE_URL), or gets a 403 when Office has no URL.
 * Logging in and out (ProcessLogin) still works, so the session stays usable by the apps.
 */

return [
	'hook' => 'ProcessController::execute',
	'type' => 'before',
	'handler' => function (HookEvent $event) {
		$wire = $event->wire();
		$user = $wire->user;
		if (!$user->isLoggedin() || $user->isSuperuser()) return;
		/** @var ProcessController $controller */
		$controller = $event->object;
		$process = $controller->getProcess();
		if ($process instanceof ProcessLogin) return;
		/** @var Framework $framework */
		$framework = $wire->modules->get('Framework');
		$office = $framework->officeUrl();
		if ($office && !$wire->config->ajax) $wire->session->location($office);
		throw new WirePermissionException(__('The ProcessWire admin is for developers. Use Office instead.'));
	},
];
