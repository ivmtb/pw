<?php

namespace ProcessWire;

/**
 * Cms config migration hook: user field and template access
 *
 * Runs on every migration, so it is idempotent.
 *
 * Access is defined on the website template only. Reserved templates (website_pages,
 * website_collection, website_menu, website_menu_item) and admin-made website_* templates
 * that set no access inherit it from the website page above them. The Cms hooks
 * (hooks/access-*.php) then limit CMS users to the websites in their "websites" field.
 *
 * Admin-made templates can be created by CMS users only when the template grants them
 * "create" (ProcessWire needs it per template): on the template's Access tab, turn access on
 * and give guest view, website-admin and website-editor view, edit and create (+ add
 * children when the template has children). See AGENTS.md.
 */

$rm = rockmigrations();

foreach (wire()->config->userTemplateIDs as $id) {
	$template = wire()->templates->get((int) $id);
	if ($template) $rm->addFieldToTemplate('websites', $template);
}

// Options of website_languages, page_templates and item_template: installed languages and
// website_* templates (also kept in sync by hooks/sync-options.php)
if (wire()->modules->isInstalled('Cms')) wire()->modules->get('Cms')->syncOptions();

// Public delivery API (/api/cms/websites/…) reads as guest
$rm->setTemplateAccess('website', 'guest', 'view');
$rm->setTemplateAccess('website', 'website-admin', 'view, edit, create, add');
$rm->setTemplateAccess('website', 'website-editor', 'view, edit, create, add');

// Once, in the migration that creates cms-user (beforeAssets.php): people who already edit
// websites (website-admin/-editor, no agent role) get it, so introducing cms-use locks nobody
// out. Not repeated: taking cms-user away later sticks.
if (wire()->config->get('cmsUserRoleIsNew') && wire()->roles->get('cms-user')->id) {
	foreach (wire()->users->find('roles=website-admin|website-editor, include=all') as $person) {
		/** @var User $person */
		if ($person->hasRole('cms-ai-agent') || $person->hasRole('cms-user')) continue;
		$person->of(false);
		$person->addRole('cms-user');
		$person->save('roles');
	}
}
