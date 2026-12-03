<?php

namespace ProcessWire;

/**
 * Field blueprint_summary
 *
 * File name = field name, prefixed with the module name: fields/summary.php → blueprint_summary.
 * Use underscores in field file names (field names allow [a-z0-9_] only) and never set 'name'.
 * Return the same array you would pass to $rm->setFieldData(); 'type' is required.
 */
return [
	'type' => 'textarea*Language', // textareaLanguage when multi-language is installed, else textarea
	'label' => 'Summary',
	'description' => 'Short plain-text summary shown in lists.',
	'rows' => 3,
	'maxlength' => 500,
];
