<?php

namespace ProcessWire;

/**
 * Config migration hook: runs after all fields, templates, roles and permissions of this
 * module are created and their settings applied. Use it for things the per-item files can't
 * express: template access, pages the schema depends on, renames and deletions.
 *
 * Other hooks: beforeAssets.php, afterAssets.php (templates exist, settings not applied yet,
 * e.g. to create a parent page a page-reference field needs), beforeData.php.
 *
 * Code here runs on every migration, so keep it idempotent.
 */

$rm = rockmigrations();

// Template access: guests can view items through the API, editors can manage them.
$rm->setTemplateAccess('blueprint_items', 'guest', 'view');
$rm->setTemplateAccess('blueprint_items', 'blueprint_editor', 'view, edit, add');
$rm->setTemplateAccess('blueprint_item', 'guest', 'view');
$rm->setTemplateAccess('blueprint_item', 'blueprint_editor', 'view, edit, create');

// Deleting a migration file does not delete the field/template. Do it explicitly, e.g.:
// $rm->deleteField('blueprint_old_field', true);
