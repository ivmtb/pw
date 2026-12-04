<?php

namespace ProcessWire;

/**
 * Get a website
 *
 * Public. The website's settings (title, logo, description and any fields the project added),
 * its languages (default first) and the names of its collections and menus.
 */

// site/modules/Cms/api/websites/[site].get.php → GET /api/cms/websites/{site}/

/** @var Cms $apiModule */
$delivery = $apiModule->delivery();
return $delivery->website($delivery->requireWebsite($params['site']));
