<?php

namespace ProcessWire;

/**
 * Field: last_name
 *
 * A person's last name. On the user template (migrations/afterData.php) and reusable on any
 * record about a person (contacts, employees).
 */
return [
	'type' => 'text',
	'label' => 'Last name',
	'maxlength' => 100,
	'textformatters' => [
		'TextformatterEntities',
	],
];
