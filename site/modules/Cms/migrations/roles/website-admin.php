<?php

namespace ProcessWire;

/**
 * Role website-admin
 *
 * Manages the websites in the user's "websites" field in the CMS app: everything a
 * website-editor does, plus the website page itself (settings). Template access is set on
 * the website template in ../afterData.php; the Cms access hooks narrow it to the user's
 * websites.
 */
return [
	'page-view',
	'page-edit',
	'page-delete',
	'page-move',
	'page-sort',
	'page-template',
];
