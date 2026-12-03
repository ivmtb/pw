<?php

namespace ProcessWire;

/**
 * Money module settings
 *
 * Defaults for every call; per-call arguments and options win.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class MoneyConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'currency' => 'EUR',
			'rounding' => 'halfUp',
			'taxRounding' => 'document',
			'decimalPoint' => ',',
			'thousandsSep' => '.',
			'currencyDisplay' => 'code',
			'currencyPosition' => 'after',
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$modules = $this->wire()->modules;

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'currency');
		$f->attr('maxlength', 3);
		$f->attr('pattern', '[A-Za-z]{3}');
		$f->label = $this->_('Default currency');
		$f->description = $this->_('ISO 4217 code (EUR, RSD, USD…), used when code passes no currency. It sets the decimal places: 2 for most currencies, 0 for JPY.');
		$f->required = true;
		$f->columnWidth = 34;
		$inputfields->add($f);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'rounding');
		$f->label = $this->_('Rounding');
		$f->addOptions([
			'halfUp' => $this->_('Half up (commercial: 0.125 → 0.13)'),
			'halfEven' => $this->_('Half even (banker\'s: 0.125 → 0.12)'),
		]);
		$f->required = true;
		$f->columnWidth = 33;
		$inputfields->add($f);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'taxRounding');
		$f->label = $this->_('VAT in document totals');
		$f->description = $this->_('Per rate from the summed base is what EN 16931 and e-invoicing systems (SEF, Peppol) expect.');
		$f->addOptions([
			'document' => $this->_('Per rate, from the summed base'),
			'line' => $this->_('Per line, summed'),
		]);
		$f->required = true;
		$f->columnWidth = 33;
		$inputfields->add($f);

		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->attr('name', '_format');
		$fieldset->label = $this->_('Formatting');
		$fieldset->icon = 'font';
		$fieldset->description = $this->_('How format() writes amounts in PDFs, emails and exports. Office and the PWA format amounts in the browser.');

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'decimalPoint');
		$f->label = $this->_('Decimal point');
		$f->required = true;
		$f->columnWidth = 25;
		$fieldset->add($f);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'thousandsSep');
		$f->label = $this->_('Thousands separator');
		$f->addOptions(['.' => '.', ',' => ',', ' ' => $this->_('space'), "\u{00A0}" => $this->_('non-breaking space'), "'" => "'", '' => $this->_('none')]);
		$f->columnWidth = 25;
		$fieldset->add($f);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'currencyDisplay');
		$f->label = $this->_('Currency');
		$f->addOptions(['code' => $this->_('Code (EUR)'), 'symbol' => $this->_('Symbol (€)'), 'none' => $this->_('None')]);
		$f->required = true;
		$f->columnWidth = 25;
		$fieldset->add($f);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'currencyPosition');
		$f->label = $this->_('Currency position');
		$f->addOptions(['after' => $this->_('After the amount'), 'before' => $this->_('Before the amount')]);
		$f->required = true;
		$f->columnWidth = 25;
		$fieldset->add($f);

		$inputfields->add($fieldset);

		$f = $modules->get('InputfieldMarkup');
		$f->attr('name', '_preview');
		$f->label = $this->_('Preview (saved settings)');
		$f->icon = 'eye';
		$f->value = $this->preview();
		$inputfields->add($f);

		return $inputfields;
	}

	/**
	 * Examples formatted and computed with the saved settings
	 *
	 */
	protected function preview(): string {
		$sanitizer = $this->wire()->sanitizer;
		try {
			/** @var Money $money */
			$money = $this->wire()->modules->get('Money');
			$items = array_fill(0, 3, ['quantity' => 1, 'price' => '0.33', 'taxRate' => 20]);
			$totals = $money->totals($items);
			$rows = [
				'format(1234567.891)' => $money->format('1234567.891'),
				'format(-0.5)' => $money->format('-0.5'),
				'decimal(0.125)' => $money->decimal('0.125'),
				'split(100, 3)' => implode(' + ', $money->split(100, 3)),
				'totals: 3 lines of 0.33, VAT 20%' => "net {$totals['net']}, VAT {$totals['tax']}, total {$totals['total']}",
			];
		} catch (\Throwable $e) {
			return '<p class="ui-state-error-text">' . $sanitizer->entities($e->getMessage()) . '</p>';
		}
		$out = '<table class="AdminDataTable AdminDataList"><tbody>';
		foreach ($rows as $label => $value) {
			$out .= '<tr><td><code>' . $sanitizer->entities($label) . '</code></td><td>' . $sanitizer->entities($value) . '</td></tr>';
		}
		return $out . '</tbody></table>';
	}
}
