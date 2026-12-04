<?php

namespace ProcessWire;

/**
 * Permission cms-use
 *
 * Use the CMS app at all, whatever else the user may do: without it the CMS shows "no access"
 * and GET /api/cms/me/websites/ answers 403. What can be edited is still decided by the
 * website roles and the user's Websites field. Given by the cms-user role.
 */
return [
	'title' => 'Use the CMS app',
];
