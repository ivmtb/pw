<?php

namespace ProcessWire;

/**
 * Field: accent_color
 *
 * The project's accent color (buttons, active navigation, focus rings, charts) in Office and
 * the CMS, set on the home page (global project settings). A hex color; empty = the default
 * ledger green from DESIGN.md. Served as theme.accent by GET /api/framework/office/; the apps
 * derive every accent token from it (see "Accent color" in DESIGN.md).
 */
return [
	'type' => 'text',
	'label' => 'Accent color',
	'description' => 'Color of buttons, active menu items and highlights in Office and the CMS, as a hex code (e.g. #0E6B57).',
	'notes' => 'Leave empty for the default green. Use a medium or dark color so white text on it stays readable.',
	'maxlength' => 7,
	'pattern' => '^#[0-9a-fA-F]{6}$',
	'placeholder' => '#0E6B57',
	'columnWidth' => 50,
];
