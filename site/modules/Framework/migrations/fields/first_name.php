<?php

namespace ProcessWire;

/**
 * Field: first_name
 *
 * A person's first name. On the user template (migrations/afterData.php) and reusable on any
 * record about a person (contacts, employees). Office and the CMS show "first_name last_name"
 * as the user's display name, falling back to the user name.
 */
return [
	'type' => 'text',
	'label' => 'First name',
	'maxlength' => 100,
	'textformatters' => [
		'TextformatterEntities',
	],
];
