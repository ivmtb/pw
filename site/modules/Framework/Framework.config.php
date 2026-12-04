<?php

namespace ProcessWire;

/**
 * Framework module settings
 *
 * Read with $modules->get('Framework')->officeUrl() / ->appUrl() / ->cmsUrl(), which fall back
 * to OFFICE_URL / APP_URL / CMS_URL from .env when a setting is empty.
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

		return $inputfields;
	}
}
