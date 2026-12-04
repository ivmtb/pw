<?php

namespace ProcessWire;

/**
 * Permission blueprint-manage
 *
 * Return the permission title (description) as a string, or an array with 'title' (and
 * 'renamedFrom' when the permission had another name before). Permission and role names use
 * hyphens, like ProcessWire's own (page-edit).
 */
return [
	'title' => 'Manage Blueprint items',
	'renamedFrom' => 'blueprint_manage',
];
