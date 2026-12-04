<?php

namespace ProcessWire;

/**
 * Config migration hook (MigrationHelper): runs after all fields, templates, roles and
 * permissions of the migrations/ folders are created and their settings applied. Use it for
 * things the per-item files can't express: template access (here: following the module's
 * permission, since modules ship permissions, not roles), pages the schema depends on and
 * deletions (renames: 'renamedFrom' in the item's file).
 *
 * Other hooks: beforeAssets.php, afterAssets.php (templates exist, settings not applied yet,
 * e.g. to create a parent page a page-reference field needs), beforeData.php.
 *
 * Code here runs on every migration, so keep it idempotent.
 */

$rm = rockmigrations();

// The module ships a permission, never a role: projects put blueprint-manage into their own
// roles (site/RockMigrations/roles/editor.php). The role that used to ship with it is removed.
if (wire()->roles->get('blueprint-editor')->id) {
	foreach (['blueprint_items', 'blueprint_item'] as $template) $rm->removeTemplateAccess($template, 'blueprint-editor');
	$rm->deleteRole('blueprint-editor', true);
}

// Template access follows the permission: every role with blueprint-manage may view, edit and
// add items; a role without it loses edit/create/add on the next migration (view, if a project
// gave it, stays). Guests can view items through the API.
$rm->setTemplateAccess('blueprint_items', 'guest', 'view');
$rm->setTemplateAccess('blueprint_item', 'guest', 'view');
$access = ['blueprint_items' => 'view, edit, add', 'blueprint_item' => 'view, edit, create'];
foreach (wire()->roles->find('name!=guest|superuser, include=all') as $role) {
	/** @var Role $role */
	foreach ($access as $name => $rights) {
		if ($role->hasPermission(Blueprint::permission_manage)) {
			$rm->setTemplateAccess($name, $role, $rights);
			continue;
		}
		$template = wire()->templates->get($name);
		$changed = false;
		foreach (['editRoles', 'createRoles', 'addRoles'] as $key) {
			$ids = (array) $template->get($key);
			if (in_array($role->id, $ids)) {
				$template->set($key, array_values(array_diff($ids, [$role->id])));
				$changed = true;
			}
		}
		if ($changed) $template->save();
	}
}

// Drop IDs of deleted roles from the access lists
foreach (array_keys($access) as $name) {
	$template = wire()->templates->get($name);
	$changed = false;
	foreach (['editRoles', 'createRoles', 'addRoles'] as $key) {
		$ids = (array) $template->get($key);
		$kept = array_values(array_filter($ids, fn($id) => wire()->roles->get((int) $id)->id));
		if ($kept !== $ids) {
			$template->set($key, $kept);
			$changed = true;
		}
	}
	if ($changed) $template->save();
}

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
