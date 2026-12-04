<?php

namespace ProcessWire;

/**
 * Office shell data
 *
 * Site name, logo and what the Office dashboard offers in its app switcher and user menu.
 * Values are null when the current user may not use them, so the front end only renders
 * what Core allows: `settings` (the site settings page, the home page) needs edit access to
 * that page, `links.admin` needs page-edit, `links.profile` needs profile-edit, `links.app`
 * (the PWA) is null until its URL is set (module settings or APP_URL in .env).
 */

// site/modules/Framework/api/office.get.php → GET /api/framework/office/

$apiRouter->requireLogin();

$adminUrl = $config->urls->httpAdmin;
/** @var Framework $framework */
$framework = $modules->get('Framework');
$home = $pages->get(1);

// Site-wide settings live on the home page. Office builds its Settings form from the
// home template's fields (GET /api/pw/templates/{template}/) and saves through JsonApi.
$logo = $home->template->hasField('logo') ? $home->getUnformatted('logo') : null;
if ($logo instanceof Pageimages) $logo = $logo->first();

return [
	'siteName' => (string) $home->getUnformatted('title'),
	'logo' => $logo instanceof Pageimage ? $logo->httpUrl . '?v=' . $logo->modified : null,
	'settings' => $home->editable() ? ['pageId' => $home->id, 'template' => $home->template->name] : null,
	'links' => [
		'admin' => $user->hasPermission('page-edit') ? $adminUrl : null,
		'profile' => $user->hasPermission('profile-edit') ? $adminUrl . 'profile/' : null,
		'app' => $framework->appUrl(),
	],
];
