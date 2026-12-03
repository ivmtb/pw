<?php

namespace ProcessWire;

/**
 * Get an ability
 *
 * Description, input schema and output schema of one ability. 404 when it doesn't exist or
 * the current user may not run it.
 */

// site/modules/Abilities/api/[namespace]/[name].get.php → GET /api/abilities/{namespace}/{name}/

/** @var Abilities $apiModule */
$ability = $apiModule->getAbility("$params[namespace]/$params[name]");
if (!$ability || !$ability->isAllowed()) throw new ApiRouterException('Ability not found', 404);

return $ability->toArray();
