<?php

namespace ProcessWire;

use Somnambulist\Components\Validation\Factory;
use Somnambulist\Components\Validation\Rule;
use Somnambulist\Components\Validation\Validation as Result;

/**
 * Validation
 *
 * Validates request data in custom API endpoints (ApiRouter) with Laravel-style rules,
 * using somnambulist/validation. Utility module: no schema, no endpoints.
 *
 *   Validation.module.php  module class (this file)
 *   classes/Rules/         ProcessWire rules (page, unique) and rules that cast types
 *                          (integer, float, numeric, boolean) or word messages by type (min,
 *                          max, between); namespace Validation\Rules
 *   messages/en.php        error messages, worded for display under a form field
 *   composer.json          somnambulist/validation, used only to update vendor/
 *   vendor/                somnambulist/validation, committed
 *
 * Usage
 * ─────────────────────────────────────────────────────────────────────
 *   $data = $modules->get('Validation')->validate($body, [
 *   	'customer'    => 'required|integer|page:template=customer',
 *   	'email'       => 'required|email|unique:customer,email',
 *   	'items'       => 'required|array|min:1',
 *   	'items.*.qty' => 'required|integer|min:1',
 *   ]);
 *   // invalid → ApiRouterException 422 { success: false, message: "Validation failed", errors: { "items.0.qty": "Required" } }
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 */
class Validation extends WireData implements Module {

	protected ?Factory $factory = null;

	public static function getModuleInfo(): array {
		return [
			'title' => 'Validation',
			'version' => 100,
			'summary' => 'Validates request data in API endpoints with Laravel-style rules (somnambulist/validation)',
			'author' => 'Ivan Milincic',
			'icon' => 'check-square-o',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'ApiRouter'],
		];
	}

	/**
	 * Validate data and return the validated values, or fail the request with 422
	 *
	 * Returns only the fields that have rules (unknown fields are dropped). Values are cast
	 * by their type rule: `integer` → int, `float` → float, `numeric` → int|float,
	 * `boolean` → bool. Optional fields that were not sent come back as null, unless they
	 * have `sometimes` (then they are left out) or `default:value`.
	 *
	 * @param array $input Data to validate, e.g. `$body` or `$input->get->getArray()`
	 * @param array $rules Field => rules, e.g. `['email' => 'required|email', 'items.*.id' => 'integer']`
	 * @param array $messages Custom messages: `'email:required' => '…'` (field + rule), `'email' => '…'` (field) or `'rule.required' => '…'` (rule)
	 * @return array Validated data
	 * @throws ApiRouterException 422 with `errors` keyed by field path (`items.0.qty`)
	 *
	 */
	public function validate(array $input, array $rules, array $messages = []): array {
		$result = $this->make($input, $rules, $messages);
		$result->validate();
		if ($result->fails()) {
			throw new ApiRouterException('Validation failed', 422, $this->errorsOf($result));
		}
		return $result->getValidData();
	}

	/**
	 * Validate data and return the errors, without throwing
	 *
	 * For code that is not an endpoint (abilities, hooks, imports) or that adds its own
	 * errors before failing.
	 *
	 * @param array $input Data to validate
	 * @param array $rules Field => rules
	 * @param array $messages Custom messages, as in validate()
	 * @return array Errors: field path => message (empty when valid)
	 *
	 */
	public function check(array $input, array $rules, array $messages = []): array {
		$result = $this->make($input, $rules, $messages);
		$result->validate();
		return $this->errorsOf($result);
	}

	/**
	 * Create a validation without running it
	 *
	 * For the library's full API: `$v->validate()`, `$v->fails()`, `$v->errors()`,
	 * `$v->getValidData()`, `$v->getInvalidData()`, `$v->setAlias()`.
	 *
	 * @param array $input
	 * @param array $rules
	 * @param array $messages Custom messages, as in validate()
	 * @return Result
	 *
	 */
	public function make(array $input, array $rules, array $messages = []): Result {
		$result = $this->factory()->make($input, array_map([$this, 'defaultFirst'], $rules));
		if ($messages) $result->messages()->add('en', $messages);
		return $result;
	}

	/**
	 * Move `default:` to the front of a field's rules, so type rules cast the default too
	 * ('integer|default:10' gives 10, not "10")
	 *
	 */
	protected function defaultFirst(array|string $rules): array|string {
		$isString = is_string($rules);
		$list = $isString ? explode('|', $rules) : $rules;
		$defaults = $others = [];
		foreach ($list as $key => $rule) {
			$isDefault = is_string($rule) && (str_starts_with($rule, 'default:') || str_starts_with($rule, 'defaults:'))
				|| $key === 'default' || $key === 'defaults';
			if ($isDefault) $defaults[$key] = $rule;
			else $others[$key] = $rule;
		}
		if (!$defaults) return $rules;
		if ($isString) return implode('|', array_merge($defaults, $others));
		return array_is_list($list) ? array_merge($defaults, $others) : $defaults + $others;
	}

	/**
	 * A rule as an object, for parameters that don't fit in a rule string
	 *
	 * `$validation->rule('in')->values($statuses)`, `$validation->rule('page', 'template=customer')`.
	 *
	 * @param string $name Rule name
	 * @param mixed ...$params Rule parameters
	 * @return Rule
	 *
	 */
	public function rule(string $name, mixed ...$params): Rule {
		$rule = $this->factory()->rule($name);
		return $params ? $rule->fillParameters($params) : $rule;
	}

	/**
	 * Register a rule for the rest of the request
	 *
	 * @param string $name Name used in rule strings
	 * @param Rule $rule
	 *
	 */
	public function addRule(string $name, Rule $rule): void {
		$this->factory()->addRule($name, $rule);
	}

	/**
	 * The library's rule factory, with this module's rules and messages
	 *
	 * @return Factory
	 *
	 */
	public function factory(): Factory {
		if ($this->factory) return $this->factory;

		require_once __DIR__ . '/vendor/autoload.php';
		$this->wire()->classLoader->addNamespace('Validation', __DIR__ . '/classes');

		$factory = new Factory();
		$rules = [
			'integer' => new \Validation\Rules\Integer(),
			'number' => new \Validation\Rules\Integer(),
			'float' => new \Validation\Rules\Decimal(),
			'numeric' => new \Validation\Rules\Numeric(),
			'boolean' => new \Validation\Rules\Boolean(),
			'min' => new \Validation\Rules\Min(),
			'max' => new \Validation\Rules\Max(),
			'between' => new \Validation\Rules\Between(),
			'page' => new \Validation\Rules\Page(),
			'unique' => new \Validation\Rules\Unique(),
		];
		foreach ($rules as $name => $rule) $factory->addRule($name, $rule);
		$factory->registerLanguageMessages('en', __DIR__ . '/messages/en.php');

		return $this->factory = $factory;
	}

	/**
	 * First error of each field, keyed by dotted path
	 *
	 */
	protected function errorsOf(Result $result): array {
		return $result->errors()->firstOfAll(':message', true);
	}
}
