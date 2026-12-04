<?php

namespace ProcessWire;

/**
 * Config migration hook (MigrationHelper): runs after all fields, templates, roles and
 * permissions of the migrations/ folders are created and their settings applied. Use it for
 * things the per-item files can't express: template access, pages the schema depends on and
 * deletions (renames: 'renamedFrom' in the item's file).
 *
 * Other hooks: beforeAssets.php, afterAssets.php (templates exist, settings not applied yet,
 * e.g. to create a parent page a page-reference field needs), beforeData.php.
 *
 * Code here runs on every migration, so keep it idempotent.
 */

$rm = rockmigrations();

// Template access: guests can view items through the API, editors can manage them.
$rm->setTemplateAccess('blueprint_items', 'guest', 'view');
$rm->setTemplateAccess('blueprint_items', 'blueprint-editor', 'view, edit, add');
$rm->setTemplateAccess('blueprint_item', 'guest', 'view');
$rm->setTemplateAccess('blueprint_item', 'blueprint-editor', 'view, edit, create');

// Deleting a migration file does not delete the field/template. Do it explicitly. Example:
// blueprint_summary was replaced by the shared field summary: move its values, then delete it.
// Idempotent: does nothing once the old field is gone.
if (wire()->fields->get('blueprint_summary')) {
	$items = wire()->pages->find('template=blueprint_item, include=all, check_access=0');
	foreach ($items as $item) {
		/** @var Page $item */
		$old = (string) $item->getUnformatted('blueprint_summary');
		if ($old === '' || (string) $item->getUnformatted('summary') !== '') continue;
		$item->of(false);
		$item->set('summary', $old);
		$item->save('summary', ['quiet' => true]);
	}
	$rm->deleteField('blueprint_summary', true);
}
