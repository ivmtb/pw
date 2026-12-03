<?php

namespace ProcessWire;

/**
 * List abilities
 *
 * Abilities the current user may run, with their input and output schemas. Filter with
 * ?category=, ?readOnly=1 or ?mcp=1.
 */

// site/modules/Abilities/api/index.get.php → GET /api/abilities/

/** @var Abilities $apiModule */
$filter = [];
if (($category = $sanitizer->name($input->get('category'))) !== '') $filter['category'] = $category;
if ($input->get('readOnly') !== null) $filter['readOnly'] = $input->get->bool('readOnly');
if ($input->get('mcp') !== null) $filter['mcp'] = $input->get->bool('mcp');

$abilities = array_values(array_map(fn($a) => $a->toArray(), $apiModule->getAllowed(null, $filter)));

return ['abilities' => $abilities, 'total' => count($abilities)];
