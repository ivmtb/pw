<?php

namespace ProcessWire;

/**
 * Permission office-use
 *
 * Use the Office app at all, whatever else the user may do: without it Office shows "no
 * access" (GET /api/framework/office/ → access.office). Data access is still decided by roles
 * and template access. Given by the office-user role.
 */
return [
	'title' => 'Use the Office app',
];
