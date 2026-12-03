<?php

namespace ProcessWire;

/**
 * Field pageactivitylog_message
 *
 * The text of one activity entry: a note written by a user or a message added by code.
 * Plain text, one language (entries record what was written, they are not translated).
 */
return [
	'type' => 'textarea',
	'label' => 'Message',
	'rows' => 3,
	'maxlength' => 5000,
	'required' => 1,
];
