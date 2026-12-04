<?php

namespace ProcessWire;

/**
 * Office shell data
 *
 * Site name, logo, theme (the project's accent color) and what the Office dashboard offers in
 * its app switcher and user menu.
 * Values are null when the current user may not use them, so the front end only renders
 * what Core allows: `settings` (the site settings page, the home page) needs edit access to
 * that page, `links.admin` and `links.profile` are for superusers only (only they may open the
 * ProcessWire admin, hooks/admin-superusers-only.php), `links.app`
 * (the PWA) is null until its URL is set (module settings or APP_URL in .env), `links.office`
 * likewise (OFFICE_URL) and needs office-use, `links.cms` needs CMS_URL, the Cms module and
 * cms-use. `access` says which apps the user may use at all (office-use, cms-use): each app
 * shows "no access" without its permission. The CMS app reads the same endpoint.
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

// Project accent color (home page "accent_color"), null for the default
$accent = $home->template->hasField('accent_color') ? trim((string) $home->getUnformatted('accent_color')) : '';
$accent = preg_match('/^#[0-9a-f]{6}$/i', $accent) ? strtolower($accent) : null;

// The application's MCP server, for users who may connect AI apps to it (mcp-use): its URL,
// and whether apps sign in with OAuth (Oauth module) or need a personal API key
$origin = ($config->https ? 'https' : 'http') . '://' . $config->httpHost . rtrim($config->urls->root, '/');
$mcp = [
	'url' => $modules->isInstalled('Mcp') && $user->hasPermission('mcp-use') ? "$origin/api/mcp/" : null,
	'oauth' => $modules->isInstalled('Oauth'),
];

// Which apps the user may use at all (superusers have every permission)
$access = [
	'office' => $user->hasPermission(Framework::permission_office),
	'cms' => $modules->isInstalled('Cms') && $user->hasPermission('cms-use'),
];
if ($logo instanceof Pageimages) $logo = $logo->first();

return [
	'siteName' => (string) $home->getUnformatted('title'),
	'logo' => $logo instanceof Pageimage ? $logo->httpUrl . '?v=' . $logo->modified : null,
	'settings' => $home->editable() ? ['pageId' => $home->id, 'template' => $home->template->name] : null,
	'theme' => ['accent' => $accent],
	'access' => $access,
	'mcp' => $mcp,
	'links' => [
		'admin' => $user->isSuperuser() ? $adminUrl : null,
		'profile' => $user->isSuperuser() ? $adminUrl . 'profile/' : null,
		'app' => $framework->appUrl(),
		'office' => $access['office'] ? $framework->officeUrl() : null,
		'cms' => $access['cms'] ? $framework->cmsUrl() : null,
	],
];
