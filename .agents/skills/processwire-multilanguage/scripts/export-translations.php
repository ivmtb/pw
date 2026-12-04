<?php

/**
 * Export the site's code translations (__(), _x(), _n() in /site/) to site/languages/{name}.csv
 *
 * Usage (from the ProcessWire root, inside DDEV):
 *   ddev exec php .agents/skills/processwire-multilanguage/scripts/export-translations.php        # every non-default language
 *   ddev exec php .agents/skills/processwire-multilanguage/scripts/export-translations.php es     # one language
 *   ddev exec php .agents/skills/processwire-multilanguage/scripts/export-translations.php es --stdout
 *
 * Exports only translated phrases of files registered for translation (Setup → Languages →
 * {language} → Site translation files), with ProcessWire's LanguagePorter (3.0.264+). The CSV
 * files are committed; site/modules/Framework/migrations/afterData.php imports them on every migration, so
 * every environment gets the same translations. Overwrites the CSV of each exported language.
 *
 * Read-only for the database.
 */

namespace ProcessWire;

$args   = array_slice($argv, 1);
$stdout = in_array('--stdout', $args, true);
$names  = array_values(array_filter($args, fn($a) => !str_starts_with($a, '--')));

$root = dirname(__DIR__, 4);
chdir($root);
include $root . '/index.php';
/** @var ProcessWire $wire */

$languages = $wire->languages;
if (!$languages) {
	fwrite(STDERR, "LanguageSupport is not installed\n");
	exit(1);
}

$list = [];
if ($names) {
	foreach ($names as $name) {
		$language = $languages->get($name);
		if (!$language || !$language->id) { fwrite(STDERR, "Unknown language '$name'\n"); exit(1); }
		$list[] = $language;
	}
} else {
	foreach ($languages as $language) if (!$language->isDefault()) $list[] = $language;
}

$dir = $wire->config->paths->site . 'languages/';
foreach ($list as $language) {
	/** @var Language $language */
	if ($language->isDefault()) { fwrite(STDERR, "Skipped '$language->name': the default language has no translations\n"); continue; }
	$csv = $language->porter()->exportCsv(['source' => 'site', 'include' => 'translated', 'exportTo' => 'string']);
	if ($stdout) { echo $csv; continue; }
	if (!is_dir($dir)) mkdir($dir, 0755, true);
	file_put_contents($dir . "$language->name.csv", $csv);
	$fp = fopen('php://memory', 'r+'); fwrite($fp, $csv); rewind($fp);
	$rows = -1; // header
	while (fgetcsv($fp, 0, ',', '"', '\\') !== false) $rows++;
	echo "site/languages/$language->name.csv: " . max(0, $rows) . " translations\n";
}
