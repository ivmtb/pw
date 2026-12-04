<?php

namespace ProcessWire;

/**
 * Field: logo
 *
 * Project logo, set on the home page (global project settings).
 */
return [
	'type' => 'image',
	'label' => 'Logo',
	'description' => 'The project logo.',
	'maxFiles' => 1,
	'outputFormat' => 2, // single image
	'extensions' => 'svg png jpg jpeg webp',
];
