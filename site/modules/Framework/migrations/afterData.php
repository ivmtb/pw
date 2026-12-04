<?php

namespace ProcessWire;

/**
 * Framework config migration hook: user profile fields, administrator access, code translations
 *
 * Runs on every migration, so it is idempotent.
 *
 * User profile: first_name, last_name and phone on every user template (first and last name
 * before email, phone after it; placed only when a field is added, so the order is not forced
 * on every run), and in the admin profile (ProcessProfile) so users with profile-edit can edit
 * their own. Office and the CMS read them from GET /api/auth/me/ (user.fields).
 *
 * Administrator: Framework::syncAdministrator() gives the administrator role everything that
 * is not withheld (new permissions and templates included).
 *
 * Code translations: imports site/languages/{name}.csv (__() strings in /site/, exported with
 * .agents/skills/processwire-multilanguage/scripts/export-translations.php) into each language,
 * so every environment gets the committed translations. A CSV change is applied by
 * `php site/modules/RockMigrations/migrate.php` (deploys run it; changed CSVs alone don't
 * trigger the automatic run). Languages are installed by site/RockMigrations/beforeAssets.php.
 */

$rm = rockmigrations();

$profileFields = ['first_name', 'last_name', 'phone'];

foreach (wire()->config->userTemplateIDs as $id) {
	$template = wire()->templates->get((int) $id);
	if (!$template) continue;
	if (!$template->hasField('first_name')) $rm->addFieldToTemplate('first_name', $template, null, 'email');
	if (!$template->hasField('last_name')) $rm->addFieldToTemplate('last_name', $template, 'first_name');
	if (!$template->hasField('phone')) $rm->addFieldToTemplate('phone', $template, 'email');
	$rm->setFieldData('first_name', ['columnWidth' => 50], $template);
	$rm->setFieldData('last_name', ['columnWidth' => 50], $template);
}

// Admin profile: users may edit their own name and phone (adds, never removes)
$profile = wire()->modules->getConfig('ProcessProfile');
$current = $profile['profileFields'] ?? [];
$missing = array_diff($profileFields, $current);
if (count($missing)) {
	$profile['profileFields'] = array_values(array_merge($current, $missing));
	wire()->modules->saveConfig('ProcessProfile', $profile);
}

// Administrator role: every permission, template and field access not withheld (also kept
// in sync by hooks/sync-administrator.php)
wire()->modules->get('Framework')->syncAdministrator();

$languages = wire()->languages;
if ($languages) {
	foreach ($languages as $language) {
		/** @var Language $language */
		$file = wire()->config->paths->site . "languages/$language->name.csv";
		if ($language->isDefault() || !is_file($file)) continue;
		$languages->importTranslationsFile($language, $file, true);
	}
}
