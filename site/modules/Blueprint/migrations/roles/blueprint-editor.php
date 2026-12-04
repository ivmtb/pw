<?php

namespace ProcessWire;

/**
 * Role blueprint-editor
 *
 * Return the role's permissions. Permissions are only added, never removed:
 * removing one here does not remove it from the role on other environments.
 * 'renamedFrom' renames an existing role (it keeps its users and template access).
 */
return [
	'page-view',
	'page-edit',
	'blueprint-manage',
	'renamedFrom' => 'blueprint_editor',
];
