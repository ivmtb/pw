<?php

namespace ProcessWire;

/**
 * Pdf module settings
 *
 * Defaults for every PDF; per-call options passed to render() win.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class PdfConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'format' => 'A4',
			'font' => 'liberationsans',
			'marginTop' => 15,
			'marginRight' => 15,
			'marginBottom' => 15,
			'marginLeft' => 15,
			'marginHeader' => 10,
			'marginFooter' => 10,
			'spacing' => 'normal',
			'dateFormat' => 'd.m.Y',
			'decimalPoint' => ',',
			'thousandsSep' => '.',
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$modules = $this->wire()->modules;

		/** @var Pdf $pdf */
		$pdf = $modules->get('Pdf');
		$this->handlePreview($pdf);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'format');
		$f->label = $this->_('Paper format');
		$f->addOptions(['A4' => 'A4', 'A4-L' => 'A4 landscape', 'A5' => 'A5', 'Letter' => 'Letter', 'Legal' => 'Legal']);
		$f->required = true;
		$f->columnWidth = 50;
		$inputfields->add($f);

		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'font');
		$f->label = $this->_('Font');
		$f->description = $this->_('All cover Latin (č ć đ š ž), Cyrillic and Greek and are embedded in the PDF. Arial itself may not be redistributed; Liberation Sans has the same letter widths and looks nearly identical. Templates can set their own with CSS font-family.');
		$f->addOptions([
			'liberationsans' => 'Arial (Liberation Sans, same metrics)',
			'dejavusans' => 'DejaVu Sans',
			'dejavusanscondensed' => 'DejaVu Sans Condensed',
			'dejavuserif' => 'DejaVu Serif',
			'freesans' => 'FreeSans',
			'freeserif' => 'FreeSerif (Times-like)',
		]);
		$f->required = true;
		$f->columnWidth = 50;
		$inputfields->add($f);

		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->attr('name', '_margins');
		$fieldset->label = $this->_('Page margins and spacing');
		$fieldset->icon = 'arrows-alt';
		$fieldset->description = $this->_('Margins in millimetres. Top and bottom grow automatically when a header or footer needs more room, so content never overlaps them. Code can override them per document with the margin option.');
		$margins = [
			'marginTop' => $this->_('Top'),
			'marginRight' => $this->_('Right'),
			'marginBottom' => $this->_('Bottom'),
			'marginLeft' => $this->_('Left'),
			'marginHeader' => $this->_('Header distance'),
			'marginFooter' => $this->_('Footer distance'),
		];
		foreach ($margins as $name => $label) {
			$f = $modules->get('InputfieldFloat');
			$f->attr('name', $name);
			$f->label = $label;
			if ($name === 'marginHeader') $f->notes = $this->_('From the top edge to the header');
			if ($name === 'marginFooter') $f->notes = $this->_('From the bottom edge to the footer');
			$f->min = 0;
			$f->max = 100;
			$f->precision = 1;
			$f->required = true;
			$f->columnWidth = str_starts_with($name, 'marginHeader') || str_starts_with($name, 'marginFooter') ? 50 : 25;
			$fieldset->add($f);
		}

		$f = $modules->get('InputfieldRadios');
		$f->attr('name', 'spacing');
		$f->label = $this->_('Spacing');
		$f->description = $this->_('Scales the space between and inside blocks (gaps, table rows, boxes). Text size stays the same.');
		$f->addOptions([
			'compact' => $this->_('Compact'),
			'normal' => $this->_('Normal'),
			'relaxed' => $this->_('Relaxed'),
		]);
		$f->optionColumns = 1;
		$f->required = true;
		$fieldset->add($f);

		$inputfields->add($fieldset);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'dateFormat');
		$f->label = $this->_('Date format');
		$f->description = $this->_('PHP date() format used by $pdf->date(), e.g. d.m.Y or Y-m-d.');
		$f->columnWidth = 34;
		$inputfields->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'decimalPoint');
		$f->label = $this->_('Decimal point');
		$f->columnWidth = 33;
		$inputfields->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'thousandsSep');
		$f->label = $this->_('Thousands separator');
		$f->columnWidth = 33;
		$inputfields->add($f);

		$inputfields->add($this->templatesFieldset($pdf));

		return $inputfields;
	}

	/**
	 * ?preview={name}[&as=html]: send the template rendered with its sample data and exit
	 *
	 * The settings page is only open to users who may configure modules.
	 *
	 */
	protected function handlePreview(Pdf $pdf): void {
		$input = $this->wire()->input;
		$name = (string) $input->get('preview');
		if ($name === '') return;
		if (!array_key_exists($name, $pdf->templates())) {
			$this->error(sprintf($this->_('Unknown PDF template: %s'), $name));
			return;
		}
		try {
			$pdf->preview($name, $input->get('as') === 'html');
		} catch (\Throwable $e) {
			$this->error(sprintf($this->_('Preview of “%1$s” failed: %2$s'), $name, $e->getMessage()));
		}
	}

	/**
	 * Table of available templates with preview buttons
	 *
	 */
	protected function templatesFieldset(Pdf $pdf): InputfieldFieldset {
		$modules = $this->wire()->modules;
		$config = $this->wire()->config;
		$url = $config->urls->admin . 'module/edit?name=Pdf';

		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->attr('name', '_templates');
		$fieldset->label = $this->_('Templates');
		$fieldset->icon = 'file-pdf-o';
		$fieldset->description = $this->_('Preview opens the template rendered with the data in its {name}.sample.php file, in a new tab. Templates by name come from site/pdf/ (site) and this module\'s templates/ (built-in); a site template overrides a built-in one with the same name.');

		/** @var MarkupAdminDataTable $table */
		$table = $modules->get('MarkupAdminDataTable');
		$table->setEncodeEntities(false);
		$table->setSortable(false);
		$table->headerRow([$this->_('Name'), $this->_('Source'), $this->_('Sample data'), '']);

		$sitePath = $config->paths->site . 'pdf/';
		$sanitizer = $this->wire()->sanitizer;
		foreach ($pdf->templates() as $name => $file) {
			$isSite = str_starts_with($file, $sitePath);
			$hasSample = is_file(preg_replace('/\.php$/', '.sample.php', $file));
			$buttons = '';
			foreach (['pdf' => ['PDF', 'file-pdf-o', false], 'html' => ['HTML', 'code', true]] as $as => [$label, $icon, $secondary]) {
				$b = $modules->get('InputfieldButton');
				$b->attr('name', "_preview_{$name}_$as");
				$b->attr('value', $label);
				$b->icon = $icon;
				$b->href = $url . '&preview=' . rawurlencode($name) . ($as === 'html' ? '&as=html' : '');
				$b->target = '_blank';
				$b->setSmall(true);
				$b->setSecondary($secondary);
				$buttons .= $b->render() . ' ';
			}
			$table->row([
				'<strong>' . $sanitizer->entities($name) . '</strong>',
				$isSite ? $this->_('Site') . ' <span class="detail">site/pdf/</span>' : $this->_('Built-in'),
				$hasSample ? $this->_('Yes') : '<span class="detail">' . $this->_('No (renders with empty data)') . '</span>',
				$buttons,
			]);
		}

		$f = $modules->get('InputfieldMarkup');
		$f->attr('name', '_templates_table');
		$f->label = $this->_('Available templates');
		$f->skipLabel = Inputfield::skipLabelHeader;
		$f->value = $table->render();
		$fieldset->add($f);

		return $fieldset;
	}
}
