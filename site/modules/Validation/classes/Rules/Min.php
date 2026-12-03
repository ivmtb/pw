<?php

namespace Validation\Rules;

use Somnambulist\Components\Validation\Rules\Min as BaseMin;

/**
 * min: the library rule, with a message worded for the kind of value
 * (number, characters of a string, items of an array, size of a file)
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Min extends BaseMin {

	use SizeMessage;

	public function check(mixed $value): bool {
		$this->message = $this->sizeMessage($value, 'rule.min');
		return parent::check($value);
	}
}
