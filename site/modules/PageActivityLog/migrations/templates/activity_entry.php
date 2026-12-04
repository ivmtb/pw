<?php

namespace ProcessWire;

/**
 * Template pageactivitylog_entry
 *
 * One activity entry, a hidden child page of the page it belongs to (any template).
 * Who and when come from the page's created user and date.
 *
 * Access: useRoles with no roles, so only superusers reach entries through JsonApi
 * (/api/pw/) and nobody can edit them there. Entries are read and added only through
 * /api/page-activity-log/{id}/ and the module's PHP API, which check the
 * pageactivitylog_view / pageactivitylog_add permissions and the parent page's access.
 * No parentTemplates: entries can go under any page. ProcessWire checks the parent's
 * noChildren/childTemplates only when a page is moved, not when it is created.
 */
return [
	'label' => 'Activity entry',
	'icon' => 'history',
	'tags' => 'PageActivityLog',
	'fields' => [
		'pageactivitylog_message',
	],
	'noChildren' => 1,
	'noMove' => 1,
	'noChangeTemplate' => 1,
	'useRoles' => 1,
];
