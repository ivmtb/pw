<?php

namespace ProcessWire;

/**
 * Blueprint module settings
 *
 * ProcessWire finds this class automatically (ModuleName.config.php → ModuleNameConfig),
 * populates the defaults on the module and builds the settings form from getInputfields().
 * Read settings as module properties: $modules->get('Blueprint')->itemsLimit
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class BlueprintConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'itemsLimit' => 20,
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();

		$f = $this->wire()->modules->get('InputfieldInteger');
		$f->attr('name', 'itemsLimit');
		$f->label = $this->_('Items limit');
		$f->description = $this->_('Maximum number of items returned by GET /api/blueprint/items/.');
		$f->min = 1;
		$inputfields->add($f);

		return $inputfields;
	}
}
