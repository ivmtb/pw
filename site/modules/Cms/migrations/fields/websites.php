<?php

namespace ProcessWire;

/**
 * Field websites
 *
 * On the user template (added in ../afterData.php): the websites a website-admin or
 * website-editor may manage in the CMS app. Superusers manage every website.
 */
return [
	'type' => 'page',
	'label' => 'Websites',
	'description' => 'Websites this user manages in the CMS (with the website-admin or website-editor role).',
	'derefAsPage' => 0, // multiple pages (PageArray)
	'inputfield' => 'InputfieldCheckboxes',
	'findPagesSelector' => 'template=website, include=all',
	'labelFieldName' => 'title',
];
