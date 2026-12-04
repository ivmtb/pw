<?php

namespace ProcessWire;

/**
 * Hook: framework/sync-administrator
 *
 * Keeps the administrator role's access complete without editing anything per feature:
 * after a module is installed or the Framework settings are saved, everything is synced;
 * after a permission, template or field is saved (a migration, or a template made in the
 * admin such as a Cms website_* template), only that item. See Framework::syncAdministrator().
 */

return [
	'hook' => ['Modules::install', 'Modules::saveConfig', 'Pages::saved(template=permission)', 'Templates::saved', 'Fields::saved'],
	'handler' => function (HookEvent $event) {
		$modules = $event->wire()->modules;
		if (!$modules->isInstalled('Framework')) return;
		if ($event->method === 'saveConfig' && wireClassName($event->arguments(0)) !== 'Framework') return;
		/** @var Framework $framework */
		$framework = $modules->get('Framework');
		// saveConfig() stores the settings but doesn't update the loaded module: use the saved ones
		if ($event->method === 'saveConfig') $framework->setArray($modules->getConfig('Framework'));
		$item = in_array($event->method, ['install', 'saveConfig'], true) ? null : $event->arguments(0);
		if ($item !== null && !($item instanceof Permission || $item instanceof Template || $item instanceof Field)) return;
		$framework->syncAdministrator($item);
	},
];
