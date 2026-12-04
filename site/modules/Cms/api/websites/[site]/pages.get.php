<?php

namespace ProcessWire;

/**
 * Get website pages
 *
 * Public. With ?path=/about/team/ one page with its field values ("/" is the home page).
 * Without it, every published page of the website in tree order, without field values
 * unless ?fields=a,b or ?fields=* asks for them: for routes and sitemaps. "url" is the page's
 * URL on the website, relative to its root.
 */

// site/modules/Cms/api/websites/[site]/pages.get.php → GET /api/cms/websites/{site}/pages/

/** @var Cms $apiModule */
$delivery = $apiModule->delivery();
$website = $delivery->requireWebsite($params['site']);
$fieldsParam = $input->get('fields');

if ($input->get('path') !== null) {
	$page = $apiModule->pageByUrl($website, (string) $input->get('path'));
	if (!$page || !$delivery->isPublic($page) || $apiModule->pageUrl($page) === null) {
		throw new ApiRouterException('Page not found', 404);
	}
	return $delivery->page($page, $delivery->fieldList($fieldsParam));
}

$items = $delivery->pages($website, $fieldsParam === null ? null : $delivery->fieldList($fieldsParam));
return ['total' => count($items), 'items' => $items];
