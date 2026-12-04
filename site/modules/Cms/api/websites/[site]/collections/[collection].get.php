<?php

namespace ProcessWire;

/**
 * List collection items
 *
 * Public. Published items of a collection, sorted by the collection's default sort unless
 * ?sort= is given. Filter with ?{field}=value (fields of the item template), ?q= (title
 * contains) or ?selector= (ProcessWire selector on the item template's fields). ?fields=a,b
 * limits the values (default all, "" for none). ?limit= (max 100, default 20), ?start=.
 */

// site/modules/Cms/api/websites/[site]/collections/[collection].get.php
//   → GET /api/cms/websites/{site}/collections/{collection}/

/** @var Cms $apiModule */
$delivery = $apiModule->delivery();
$website = $delivery->requireWebsite($params['site']);
$collection = $apiModule->collection($website, $params['collection'], true);
if (!$collection || !$delivery->isPublic($collection)) throw new ApiRouterException('Collection not found', 404);

return $delivery->items($collection, $input->get->getArray());
