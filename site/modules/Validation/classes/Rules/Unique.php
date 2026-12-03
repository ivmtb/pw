<?php

namespace Validation\Rules;

use ProcessWire\WireException;
use Somnambulist\Components\Validation\Rule;
use function ProcessWire\wire;

/**
 * unique:template,field[,exceptId]: no page of the template (including unpublished and
 * trashed ones) has this value in the field
 *
 *   'email' => 'required|email|unique:customer,email'           // create
 *   'email' => "required|email|unique:customer,email,{$page->id}" // update: ignore this page
 *
 * The field can be any field of the template, or `name`.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Unique extends Rule {

	protected string $message = 'rule.unique';
	protected array $fillableParams = ['template', 'field', 'except'];

	public function check(mixed $value): bool {
		$this->assertHasRequiredParameters(['template', 'field']);
		if (!is_scalar($value)) return false;

		$templateName = (string) $this->parameter('template');
		$fieldName = (string) $this->parameter('field');
		$template = wire()->templates->get($templateName);
		if (!$template) throw new WireException("Validation rule unique: unknown template '$templateName'");
		if ($fieldName !== 'name' && !$template->hasField($fieldName)) {
			throw new WireException("Validation rule unique: template '$templateName' has no field '$fieldName'");
		}

		$selector = [
			['template', '=', $template->name],
			[$fieldName, '=', (string) $value],
			['include', '=', 'all'],
		];
		$except = (int) $this->parameter('except', 0);
		if ($except > 0) $selector[] = ['id', '!=', $except];

		return wire()->pages->count($selector) === 0;
	}
}
