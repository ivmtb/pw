<?php

namespace ProcessWire;

/**
 * Get a menu
 *
 * Public. The menu's published items as a tree: each with its label, URL (a page's URL on
 * the website, or the external URL), pageId when it links to a page, newTab and children.
 */

// site/modules/Cms/api/websites/[site]/menus/[menu].get.php → GET /api/cms/websites/{site}/menus/{menu}/

/** @var Cms $apiModule */
$delivery = $apiModule->delivery();
$website = $delivery->requireWebsite($params['site']);
$menu = $apiModule->menu($website, $params['menu'], true);
if (!$menu || !$delivery->isPublic($menu)) throw new ApiRouterException('Menu not found', 404);

return $delivery->menu($menu);
