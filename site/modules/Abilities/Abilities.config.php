<?php

namespace ProcessWire;

/**
 * Abilities module settings
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class AbilitiesConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'logCalls' => 1,
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();

		$f = $this->wire()->modules->get('InputfieldCheckbox');
		$f->attr('name', 'logCalls');
		$f->label = $this->_('Log ability calls');
		$f->description = $this->_('Write every run (ability, caller, user, API client, outcome) to the "abilities" log. Input values are never logged.');
		$inputfields->add($f);

		/** @var Abilities $abilities */
		$abilities = $this->wire()->modules->get('Abilities');
		$rows = [];
		foreach ($abilities->getAll() as $ability) {
			$source = $ability->source === 'code' ? 'code' : str_replace($this->wire()->config->paths->root, '/', $ability->source);
			$rows[] = '<tr><td><code>' . $this->wire()->sanitizer->entities($ability->name) . '</code></td><td>'
				. $this->wire()->sanitizer->entities($ability->label) . '</td><td>'
				. ($ability->mcp !== false ? 'MCP' : '') . '</td><td><small>' . $this->wire()->sanitizer->entities($source) . '</small></td></tr>';
		}
		$f = $this->wire()->modules->get('InputfieldMarkup');
		$f->label = $this->_('Registered abilities');
		$f->icon = 'bolt';
		$f->value = $rows
			? '<table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Name</th><th>Label</th><th></th><th>Source</th></tr></thead><tbody>' . implode('', $rows) . '</tbody></table>'
			: '<p>' . $this->_('No abilities yet. Add files to site/abilities/ or a module\'s abilities/ folder.') . '</p>';
		$inputfields->add($f);

		return $inputfields;
	}
}
