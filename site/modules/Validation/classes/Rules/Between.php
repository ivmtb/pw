<?php

namespace Validation\Rules;

use Somnambulist\Components\Validation\Rules\Between as BaseBetween;

/**
 * between: the library rule, with a message worded for the kind of value
 * (number, characters of a string, items of an array, size of a file)
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Between extends BaseBetween {

	use SizeMessage;

	public function check(mixed $value): bool {
		$this->message = $this->sizeMessage($value, 'rule.between');
		return parent::check($value);
	}
}
