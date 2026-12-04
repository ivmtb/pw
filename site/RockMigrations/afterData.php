<?php

namespace ProcessWire;

/**
 * Runs after all fields, templates, roles and permissions have their settings
 *
 * Code translations: imports site/languages/{name}.csv (__() strings in /site/, exported with
 * .agents/skills/processwire-multilanguage/scripts/export-translations.php) into each language,
 * so every environment gets the committed translations. A CSV change is applied by
 * `php site/modules/RockMigrations/migrate.php` (deploys run it; changed CSVs alone don't
 * trigger the automatic run).
 *
 * Framework: installed here so every environment has the Office shell endpoint
 * (GET /api/framework/office/) and the admin links to Office and the App.
 */

rockmigrations()->installModule('Framework');

$languages = wire()->languages;
if ($languages) {
	foreach ($languages as $language) {
		/** @var Language $language */
		$file = wire()->config->paths->site . "languages/$language->name.csv";
		if ($language->isDefault() || !is_file($file)) continue;
		$languages->importTranslationsFile($language, $file, true);
	}
}
