<?php

namespace ProcessWire;

/**
 * Role blueprint_editor
 *
 * Return the role's permissions. Permissions are only added, never removed:
 * removing one here does not remove it from the role on other environments.
 */
return [
	'page-view',
	'page-edit',
	'blueprint_manage',
];
