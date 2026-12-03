<?php

namespace Validation\Rules;

use Somnambulist\Components\Validation\Rules\Max as BaseMax;

/**
 * max: the library rule, with a message worded for the kind of value
 * (number, characters of a string, items of an array, size of a file)
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Max extends BaseMax {

	use SizeMessage;

	public function check(mixed $value): bool {
		$this->message = $this->sizeMessage($value, 'rule.max');
		return parent::check($value);
	}
}
