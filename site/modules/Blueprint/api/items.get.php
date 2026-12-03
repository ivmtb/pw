<?php

namespace ProcessWire;

/**
 * List Blueprint items
 *
 * Returns the newest published Blueprint items the current user can view. The maximum
 * number of items is set in the module settings (itemsLimit).
 */

// site/modules/Blueprint/api/items.get.php → GET /api/blueprint/items/
// The docblock above must come right after the namespace (before any `use`):
// ApiRouter reads it for the OpenAPI summary and description.

use Blueprint\ItemMapper;

/** @var Blueprint $apiModule */
$items = $apiModule->findItems();

$data = [];
foreach ($items as $item) {
	if (!$item->viewable(false)) continue;
	$data[] = ItemMapper::toArray($item);
}

return [
	'items' => $data,
	'total' => $items->getTotal(),
];
