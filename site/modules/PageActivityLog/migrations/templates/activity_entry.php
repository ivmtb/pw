<?php

namespace ProcessWire;

/**
 * Template activity_entry
 *
 * One activity entry, a hidden child page of the page it belongs to (any template).
 * Who and when come from the page's created user and date.
 *
 * Access: useRoles with no roles, so only superusers reach entries through JsonApi
 * (/api/pw/) and nobody can edit them there. Entries are read and added only through
 * /api/page-activity-log/{id}/ and the module's PHP API, which check the
 * activity-log-view / activity-log-add permissions and the parent page's access.
 * noAdministrator: the administrator role (Framework) doesn't get access here either.
 * No parentTemplates: entries can go under any page. ProcessWire checks the parent's
 * noChildren/childTemplates only when a page is moved, not when it is created.
 */
return [
	'label' => 'Activity entry',
	'icon' => 'history',
	'tags' => 'PageActivityLog',
	'fields' => [
		// shared field, required in this template only (field context)
		'message' => ['required' => 1],
	],
	'noChildren' => 1,
	'noMove' => 1,
	'noChangeTemplate' => 1,
	'useRoles' => 1,
	'noAdministrator' => 1,
	'renamedFrom' => 'pageactivitylog_entry',
];
