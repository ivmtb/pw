<?php

namespace ProcessWire;

/**
 * Websites I manage
 *
 * For the CMS app (login and cms-use required). The websites the current user manages: all for
 * superusers, otherwise those in the user's "websites" field (with the website-admin or
 * website-editor role). Each with the user's role on it, its languages, the templates offered
 * for new pages and the IDs of its parts, so the app can build its website switcher and
 * sidebar; pages and items are then read and written through JsonApi (/api/pw/).
 */

// site/modules/Cms/api/me/websites.get.php → GET /api/cms/me/websites/

$apiRouter->requireLogin();
// The CMS app at all: cms-use (role cms-user), whatever the website roles say
if (!$user->hasPermission(Cms::permission_use)) throw new ApiRouterException('You may not use the CMS app', 403);

/** @var Cms $apiModule */
$cms = $apiModule;
$items = [];
// Each website's MCP server, for users who may connect AI apps to it (cms-mcp-use)
$mcpBase = $modules->isInstalled('Mcp') && $user->hasPermission(Cms::permission_mcp)
	? ($config->https ? 'https' : 'http') . '://' . $config->httpHost . rtrim($config->urls->root, '/') . '/api/cms/mcp/'
	: null;
foreach ($cms->websitesFor() as $website) {
	$pagesRoot = $cms->pagesRoot($website);
	$collections = [];
	foreach ($cms->collections($website) as $collection) {
		$config = $cms->collectionConfig($collection);
		$collections[] = [
			'id' => $collection->id,
			'name' => $collection->name,
			'title' => (string) $collection->getUnformatted('title'),
			'published' => !$collection->isUnpublished(),
		] + $config;
	}
	$menus = [];
	foreach ($cms->menus($website) as $menu) {
		$menus[] = ['id' => $menu->id, 'name' => $menu->name, 'title' => (string) $menu->getUnformatted('title')];
	}
	$items[] = [
		'id' => $website->id,
		'name' => $website->name,
		'title' => (string) $website->getUnformatted('title'),
		'published' => !$website->isUnpublished(),
		'hidden' => $website->isHidden(), // only superusers get hidden websites
		'role' => $cms->roleOn($website),
		'languages' => $cms->languages($website),
		'pageTemplates' => $cms->pageTemplates($website),
		'pagesId' => $pagesRoot?->id,
		'collections' => $collections,
		'menus' => $menus,
		'mcpUrl' => $mcpBase ? "$mcpBase$website->name/" : null,
	];
}

return ['items' => $items];
