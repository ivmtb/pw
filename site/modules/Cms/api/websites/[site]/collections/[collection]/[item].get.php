<?php

namespace ProcessWire;

/**
 * Get a collection item
 *
 * Public. One published item by name or ID, with its field values (?fields=a,b to limit).
 */

// site/modules/Cms/api/websites/[site]/collections/[collection]/[item].get.php
//   → GET /api/cms/websites/{site}/collections/{collection}/{item}/

/** @var Cms $apiModule */
$delivery = $apiModule->delivery();
$website = $delivery->requireWebsite($params['site']);
$collection = $apiModule->collection($website, $params['collection'], true);
if (!$collection || !$delivery->isPublic($collection)) throw new ApiRouterException('Collection not found', 404);

$template = $apiModule->collectionConfig($collection)['itemTemplate'];
$key = $params['item'];
$selector = ctype_digit($key) ? 'id=' . (int) $key : 'name=' . $sanitizer->pageName($key);
$item = $template ? $collection->child("template=$template, $selector, include=hidden") : null;
if (!$item || !$item->id || !$delivery->isPublic($item)) throw new ApiRouterException('Item not found', 404);

return $delivery->item($item, $delivery->fieldList($input->get('fields')));
