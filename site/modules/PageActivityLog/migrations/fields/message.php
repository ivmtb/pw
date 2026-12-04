<?php

namespace ProcessWire;

/**
 * Field message
 *
 * Shared plain-text message, reusable by any template that needs one (activity entries, notes,
 * comments). Generic settings only: per-template settings (required, label, rows) go in the
 * template's 'fields' list (field context), see ../templates/activity_entry.php.
 * One language: a message records what was written, it is not translated.
 */
return [
	'type' => 'textarea',
	'label' => 'Message',
	'rows' => 3,
	// generic: not required, no length limit (activity entries: required in the template, max
	// length checked by the POST endpoint). Set explicitly to reset the settings of the old field.
	'required' => 0,
	'maxlength' => 0,
	'renamedFrom' => ['activity_message', 'pageactivitylog_message'],
];
