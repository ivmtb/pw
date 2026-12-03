<?php

namespace ProcessWire;

/**
 * MCP module settings
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class McpConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'serverTitle' => '',
			'instructions' => '',
			'maxDownloadMb' => 10,
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$modules = $this->wire()->modules;
		$url = $this->wire()->config->urls->httpRoot . 'api/mcp/';

		$f = $modules->get('InputfieldMarkup');
		$f->label = $this->_('Connecting');
		$f->icon = 'plug';
		$f->value = '<p>' . sprintf($this->_('Server URL: %s'), "<code>$url</code>") . '</p><p>'
			. $this->_('Users need the "mcp_use" permission (through a role) and a personal API key: edit the user and choose "Generate a key". Clients send it as "Authorization: Bearer pwk_…".') . '</p><p>'
			. $this->_('Content tools come from templates with an "mcp" setting in their RockMigrations file, e.g. \'mcp\' => [\'find\', \'get\', \'create\', \'update\']. Other tools are abilities with \'mcp\' => true.') . '</p>';
		$inputfields->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'serverTitle');
		$f->label = $this->_('Server title');
		$f->description = $this->_('Name shown in MCP clients. Default: the host name.');
		$inputfields->add($f);

		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', 'instructions');
		$f->label = $this->_('Instructions for the model');
		$f->description = $this->_('Added to the generated instructions (user, content types, safety rules). Describe the site, tone, or rules for content, e.g. "Articles are written in British English".');
		$f->rows = 5;
		$inputfields->add($f);

		$f = $modules->get('InputfieldInteger');
		$f->attr('name', 'maxDownloadMb');
		$f->label = $this->_('Maximum file size for files added by URL (MB)');
		$f->min = 1;
		$f->max = 200;
		$inputfields->add($f);

		return $inputfields;
	}
}
