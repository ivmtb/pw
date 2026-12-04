<?php

namespace ProcessWire;

/**
 * Framework module settings
 *
 * Read with $modules->get('Framework')->officeUrl() / ->appUrl() / ->cmsUrl(), which fall back
 * to OFFICE_URL / APP_URL / CMS_URL from .env when a setting is empty.
 *
 * withholdModules / withholdPermissions: features the administrator role doesn't get (e.g. a
 * SaaS plan without them). Saving applies them at once (hooks/sync-administrator.php).
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class FrameworkConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'officeUrl' => '',
			'appUrl' => '',
			'cmsUrl' => '',
			'withholdModules' => [],
			'withholdPermissions' => [],
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$modules = $this->wire()->modules;

		$f = $modules->get('InputfieldURL');
		$f->attr('name', 'officeUrl');
		$f->label = $this->_('Office URL');
		$f->description = $this->_('Where the Office dashboard runs, e.g. https://office.example.com. Linked from the ProcessWire admin user menu.');
		$f->notes = $this->_('Leave empty to use OFFICE_URL from .env (recommended: it differs per environment).');
		$f->columnWidth = 50;
		$inputfields->add($f);

		$f = $modules->get('InputfieldURL');
		$f->attr('name', 'appUrl');
		$f->label = $this->_('App (PWA) URL');
		$f->description = $this->_('Where the PWA runs, e.g. https://app.example.com. Linked from Office and the ProcessWire admin user menu.');
		$f->notes = $this->_('Leave empty to use APP_URL from .env. With neither, the App link is hidden.');
		$f->columnWidth = 50;
		$inputfields->add($f);

		$f = $modules->get('InputfieldURL');
		$f->attr('name', 'cmsUrl');
		$f->label = $this->_('CMS URL');
		$f->description = $this->_('Where the CMS app runs (Cms module), e.g. https://cms.example.com. Linked from the ProcessWire admin user menu.');
		$f->notes = $this->_('Leave empty to use CMS_URL from .env. With neither, the CMS link is hidden.');
		$f->columnWidth = 50;
		$inputfields->add($f);

		/** @var InputfieldFieldset $fieldset */
		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->label = $this->_('Withhold from administrators');
		$fieldset->icon = 'user-secret';
		$fieldset->description = $this->_('The **administrator** role gets every permission and full access to every template and field, including those of features added later. List here what administrators of this installation should not get, e.g. features outside their plan. Saving applies it at once.');
		$fieldset->notes = $this->_('Always withheld: AI access (mcp-use, cms-mcp-use) and the CMS (cms-use): give those with their own roles. Only superusers open the ProcessWire admin.');
		$inputfields->add($fieldset);

		$helper = $modules->isInstalled('MigrationHelper') ? $modules->get('MigrationHelper') : null;
		/** @var InputfieldAsmSelect $f */
		$f = $modules->get('InputfieldAsmSelect');
		$f->attr('name', 'withholdModules');
		$f->label = $this->_('Modules');
		$f->description = $this->_('Their permissions, templates and fields (the module\'s migrations/ folder).');
		foreach ($helper ? array_keys($helper->getSources()) : [] as $module) {
			if ($module === 'Framework') continue;
			$f->addOption($module, $modules->getModuleInfoProperty($module, 'title') ?: $module);
		}
		$f->columnWidth = 50;
		$fieldset->add($f);

		/** @var InputfieldAsmSelect $f */
		$f = $modules->get('InputfieldAsmSelect');
		$f->attr('name', 'withholdPermissions');
		$f->label = $this->_('Permissions');
		$f->description = $this->_('Single permissions, e.g. user-admin or page-delete.');
		foreach ($this->wire()->permissions->find('include=all, sort=name') as $permission) {
			if ($permission->name === 'page-view' || in_array($permission->name, Framework::administratorNever, true)) continue;
			$f->addOption($permission->name, "$permission->name: $permission->title");
		}
		$f->columnWidth = 50;
		$fieldset->add($f);

		return $inputfields;
	}
}
