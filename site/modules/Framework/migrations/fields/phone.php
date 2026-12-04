<?php

namespace ProcessWire;

/**
 * Field: phone
 *
 * A phone number as typed, international format preferred (+381 11 123 4567). Plain text,
 * not a number: keeps the leading +, zeros and spacing. On the user template
 * (migrations/afterData.php) and reusable on customers, suppliers, contacts.
 */
return [
	'type' => 'text',
	'label' => 'Phone',
	'maxlength' => 30,
	'pattern' => '^\+?[0-9 \(\)\.\/\-]{3,30}$',
	'placeholder' => '+381 11 123 4567',
	'notes' => 'Digits, spaces and + ( ) . / - only.',
	'textformatters' => [
		'TextformatterEntities',
	],
];
