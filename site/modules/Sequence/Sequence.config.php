<?php

namespace ProcessWire;

/**
 * Sequence module settings
 *
 * Patterns only. Counters are shown read-only: they change through next(), issue() and setCurrent().
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class SequenceConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'pattern' => '{Y}-{n:5}',
			'series' => '',
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$modules = $this->wire()->modules;

		$tokens = $this->_('Tokens: {n} number, {n:5} number padded to 5 digits, {Y} year (2026), {y} year (26), {m} month (03). Other text is kept as is, e.g. a prefix: INV-{Y}-{n:5}. The counter restarts every month with {m}, every year with {Y} or {y}, never without them.');

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'pattern');
		$f->label = $this->_('Default pattern');
		$f->description = $tokens;
		$f->notes = $this->_('Used by series that have no line below and no pattern in code.');
		$f->required = true;
		$inputfields->add($f);

		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', 'series');
		$f->label = $this->_('Pattern per series');
		$f->description = $this->_('One "series = pattern" per line. These win over the pattern a module passes in code.');
		$f->notes = $this->_("Example:\ninvoice = {Y}-{n:5}\noffer = P-{Y}-{n:4}\ninvoice.shop2 = S2-{y}/{n:4}\nChanging whether a pattern has {Y}/{y}/{m} starts a new counter.");
		$f->attr('rows', 6);
		$inputfields->add($f);

		$f = $modules->get('InputfieldMarkup');
		$f->attr('name', '_counters');
		$f->label = $this->_('Counters');
		$f->icon = 'list-ol';
		$f->description = $this->_('Last number taken per series and period, with the next one. Starting values are set in code with setCurrent() (see the module docs).');
		$f->value = $this->counters();
		$inputfields->add($f);

		return $inputfields;
	}

	/**
	 * Table of counters with the next number of each series
	 *
	 */
	protected function counters(): string {
		$sanitizer = $this->wire()->sanitizer;
		try {
			/** @var Sequence $sequence */
			$sequence = $this->wire()->modules->get('Sequence');
			$rows = $sequence->counters();
			$errors = [];
			foreach ($sequence->seriesPatterns() as $name => $pattern) {
				try {
					$sequence->validatePattern($pattern);
				} catch (WireException $e) {
					$errors[] = $e->getMessage();
				}
			}
		} catch (\Throwable $e) {
			return '<p class="ui-state-error-text">' . $sanitizer->entities($e->getMessage()) . '</p>';
		}
		$out = '';
		foreach ($errors as $error) $out .= '<p class="ui-state-error-text">' . $sanitizer->entities($error) . '</p>';
		if (!$rows) return $out . '<p>' . $this->_('No numbers taken yet.') . '</p>';
		$out .= '<table class="AdminDataTable AdminDataList"><thead><tr><th>' . $this->_('Series') . '</th><th>' .
			$this->_('Period') . '</th><th>' . $this->_('Last') . '</th><th>' . $this->_('Next now') . '</th></tr></thead><tbody>';
		foreach ($rows as $row) {
			$out .= '<tr><td><code>' . $sanitizer->entities($row['name']) . '</code></td><td>' .
				$sanitizer->entities($row['period'] === '' ? '–' : $row['period']) . '</td><td>' . $row['value'] . '</td><td>';
			try {
				$now = $sequence->period($sequence->patternOf($row['name']), time());
				$out .= $now === $row['period'] ? $sanitizer->entities($sequence->peek($row['name'])) : '–';
			} catch (WireException $e) {
				$out .= '<span class="ui-state-error-text">' . $sanitizer->entities($e->getMessage()) . '</span>';
			}
			$out .= '</td></tr>';
		}
		return $out . '</tbody></table>';
	}
}
