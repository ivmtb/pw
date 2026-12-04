<?php

namespace ProcessWire;

/**
 * Role website-editor
 *
 * Edits pages, collection items and menus of the websites in the user's "websites" field.
 * Can't edit the website page itself (settings): that is website-admin.
 */
return [
	'page-view',
	'page-edit',
	'page-delete',
	'page-move',
	'page-sort',
	'page-template',
];
