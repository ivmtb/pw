<?php

namespace ProcessWire;

/**
 * Field website_languages
 *
 * Website setting: the languages the website uses. An options field, not a page reference,
 * because language pages live under the admin and JsonApi never returns admin pages. The
 * options (value = language name, title = language title) are kept in sync with the installed
 * languages by Cms::syncOptions(). None checked: every language. The default language is the
 * site's default language when checked, else the first checked one.
 */
return [
	'type' => 'options',
	'label' => 'Languages',
	'description' => 'Languages this website uses.',
	'notes' => 'None checked: every language.',
	'inputfieldClass' => 'InputfieldCheckboxes',
	'optionColumns' => 1,
];
