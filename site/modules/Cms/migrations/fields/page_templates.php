<?php

namespace ProcessWire;

/**
 * Field page_templates
 *
 * Website setting: the templates the CMS offers for new pages under "pages". Options
 * (value = template name, title = template label) are every non-reserved website_* template,
 * kept in sync by Cms::syncOptions() when templates are saved or deleted. None checked:
 * every website_* template that no collection uses as its item template.
 */
return [
	'type' => 'options',
	'label' => 'Page templates',
	'description' => 'Templates offered for new pages.',
	'notes' => 'None checked: every website_* template that is not a collection\'s item template.',
	'inputfieldClass' => 'InputfieldCheckboxes',
	'optionColumns' => 1,
];
