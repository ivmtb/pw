<?php

namespace ProcessWire;

/**
 * AutoloadHooks module settings page: lists the discovered hooks
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class AutoloadHooksConfig extends ModuleConfig {

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$sanitizer = $this->wire()->sanitizer;

		/** @var AutoloadHooks $autoloadHooks */
		$autoloadHooks = $this->wire()->modules->get('AutoloadHooks');
		$rows = [];
		foreach ($autoloadHooks->refresh() as $hook) { // rediscover, so the list is current
			$rows[] = '<tr>'
				. '<td><code>' . $sanitizer->entities($hook['id']) . '</code></td>'
				. '<td><code>' . $sanitizer->entities(implode(', ', $hook['hook'])) . '</code></td>'
				. '<td>' . $sanitizer->entities($hook['type']) . '</td>'
				. '<td>' . $sanitizer->entities((string) $hook['priority']) . '</td>'
				. '<td>' . $sanitizer->entities($hook['when']) . '</td>'
				. '<td><small>' . $sanitizer->entities('/' . $hook['file']) . '</small></td>'
				. '</tr>';
		}

		/** @var InputfieldMarkup $f */
		$f = $this->wire()->modules->get('InputfieldMarkup');
		$f->label = $this->_('Hooks');
		$f->icon = 'plug';
		$f->description = $this->_('Hook files in site/hooks/ and in the hooks/ folders of installed site modules. They are discovered again on Modules → Refresh and when this page is opened') . ($this->wire()->config->debug ? $this->_(', and on every request while $config->debug is on.') : '.');
		$f->value = $rows
			? '<table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Id</th><th>Hook</th><th>Type</th><th>Priority</th><th>When</th><th>File</th></tr></thead><tbody>' . implode('', $rows) . '</tbody></table>'
			: '<p>' . $this->_('No hooks yet. Add files to site/hooks/ or a module\'s hooks/ folder.') . '</p>';
		$inputfields->add($f);

		return $inputfields;
	}
}
