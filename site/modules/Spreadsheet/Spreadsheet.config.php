<?php

namespace ProcessWire;

/**
 * Spreadsheet module settings
 *
 * Defaults for every call; per-call options win.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class SpreadsheetConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'csvDelimiter' => ',',
			'csvDecimalPoint' => '.',
			'csvEncoding' => 'Windows-1250',
			'dateFormat' => 'dd.mm.yyyy',
			'dateTimeFormat' => 'dd.mm.yyyy hh:mm',
			'maxRows' => 10000,
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$modules = $this->wire()->modules;

		$fs = $modules->get('InputfieldFieldset');
		$fs->label = $this->_('CSV');
		$fs->description = $this->_('XLSX files need none of this. CSV is plain text, so Excel opens it with the separators of the computer\'s region: in most of Europe that is ";" with a decimal comma.');
		$inputfields->add($fs);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'csvDelimiter');
		$f->label = $this->_('Delimiter of exported CSV');
		$f->notes = $this->_('Imported CSV files are detected (, ; tab |).');
		$f->addOptions([
			',' => $this->_('Comma ,'),
			';' => $this->_('Semicolon ;'),
			'tab' => $this->_('Tab'),
		]);
		$f->required = true;
		$f->columnWidth = 34;
		$fs->add($f);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'csvDecimalPoint');
		$f->label = $this->_('Decimal point of numbers in exported CSV');
		$f->addOptions([
			'.' => $this->_('Point: 1234.50'),
			',' => $this->_('Comma: 1234,50'),
		]);
		$f->required = true;
		$f->columnWidth = 33;
		$fs->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'csvEncoding');
		$f->label = $this->_('Encoding of imported CSV that is not UTF-8');
		$f->description = $this->_('Older Excel versions save CSV in the region\'s code page.');
		$f->notes = $this->_('Windows-1250 (Central Europe, Serbian Latin), Windows-1251 (Cyrillic), Windows-1252 (Western Europe).');
		$f->required = true;
		$f->columnWidth = 33;
		$fs->add($f);

		$fs = $modules->get('InputfieldFieldset');
		$fs->label = $this->_('XLSX');
		$inputfields->add($fs);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'dateFormat');
		$f->label = $this->_('Date format');
		$f->description = $this->_('Excel format code, e.g. dd.mm.yyyy, d/m/yyyy, yyyy-mm-dd. Dates stay real dates, so Excel can sort and filter them.');
		$f->required = true;
		$f->columnWidth = 50;
		$fs->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'dateTimeFormat');
		$f->label = $this->_('Date and time format');
		$f->description = $this->_('Excel format code, e.g. dd.mm.yyyy hh:mm.');
		$f->required = true;
		$f->columnWidth = 50;
		$fs->add($f);

		$fs = $modules->get('InputfieldFieldset');
		$fs->label = $this->_('Import');
		$inputfields->add($fs);

		$f = $modules->get('InputfieldInteger');
		$f->attr('name', 'maxRows');
		$f->label = $this->_('Most rows per import');
		$f->description = $this->_('Imports run within one request; larger files must be split. Code can pass its own `maxRows`.');
		$f->attr('min', 1);
		$f->required = true;
		$fs->add($f);

		return $inputfields;
	}
}
