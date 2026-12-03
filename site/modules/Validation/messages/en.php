<?php

/**
 * Error messages of the Validation module (English)
 *
 * Worded to be shown under a form field, so they don't repeat the field name: errors are
 * already keyed by field ({ "email": "Must be a valid email address" }), like JsonApi and
 * Abilities errors. Rules that compare with other fields name them (:field, :fields).
 *
 * Overrides the library's own messages (vendor/somnambulist/validation/src/Resources/i18n/en.php).
 * Per call: $validation->validate($input, $rules, ['email:unique' => 'This email is already registered']).
 *
 * Copyright 2026 by Ivan Milincic
 *
 */

return [
	'and' => 'and',
	'or' => 'or',

	'rule.default' => 'Not valid',
	'rule.accepted' => 'Must be accepted',
	'rule.after' => 'Must be a date after :time',
	'rule.alpha' => 'Only letters are allowed',
	'rule.alpha_dash' => 'Only letters, numbers, - and _ are allowed',
	'rule.alpha_num' => 'Only letters and numbers are allowed',
	'rule.alpha_spaces' => 'Only letters and spaces are allowed',
	'rule.any_of' => 'Each value must be one of: :allowed_values',
	'rule.array' => 'Must be a list',
	'rule.array_must_have_keys' => 'Must have all of these keys: :keys',
	'rule.array_can_only_have_keys' => 'Only these keys are allowed: :keys',
	'rule.before' => 'Must be a date before :time',
	'rule.between' => 'Must be between :min and :max',
	'rule.between.string' => 'Needs between :min and :max characters',
	'rule.between.array' => 'Needs between :min and :max items',
	'rule.between.file' => 'File size must be between :min and :max bytes',
	'rule.boolean' => 'Must be true or false',
	'rule.date' => 'Must be a valid date (:format)',
	'rule.default_value' => 'Defaults to :default',
	'rule.different' => 'Must be different from :field',
	'rule.digits' => 'Must be exactly :length digits',
	'rule.digits_between' => 'Must have between :min and :max digits',
	'rule.email' => 'Must be a valid email address',
	'rule.ends_with' => 'Must end with :compare_with',
	'rule.exists' => 'Not found',
	'rule.extension' => 'File must be one of: :allowed_extensions',
	'rule.float' => 'Must be a number',
	'rule.in' => 'Must be one of: :allowed_values',
	'rule.integer' => 'Must be a whole number',
	'rule.ip' => 'Must be a valid IP address',
	'rule.ipv4' => 'Must be a valid IPv4 address',
	'rule.ipv6' => 'Must be a valid IPv6 address',
	'rule.json' => 'Must be valid JSON',
	'rule.length' => 'Must be exactly :length characters',
	'rule.lowercase' => 'Must be lowercase',
	'rule.max' => 'Must be at most :max',
	'rule.max.string' => 'Allows at most :max characters',
	'rule.max.array' => 'Allows at most :max items',
	'rule.max.file' => 'File is too large (at most :max)',
	'rule.mimes' => 'File type must be one of: :allowed_types',
	'rule.min' => 'Must be at least :min',
	'rule.min.string' => 'Needs at least :min characters',
	'rule.min.array' => 'Needs at least :min items',
	'rule.min.file' => 'File is too small (at least :min)',
	'rule.not_in' => 'Must not be one of: :disallowed_values',
	'rule.numeric' => 'Must be a number',
	'rule.page' => 'Not found',
	'rule.phone_number' => 'Must be a phone number in international format (+381…)',
	'rule.present' => 'Must be present',
	'rule.prohibited' => 'Not allowed',
	'rule.prohibited_if' => 'Not allowed when :field is :values',
	'rule.prohibited_unless' => 'Not allowed unless :field is :values',
	'rule.prohibited_with' => 'Not allowed together with :fields',
	'rule.prohibited_with_all' => 'Not allowed together with all of :fields',
	'rule.prohibited_without' => 'Not allowed when any of :fields is missing',
	'rule.prohibited_without_all' => 'Not allowed when all of :fields are missing',
	'rule.regex' => 'Format is not valid',
	'rule.rejected' => 'Must be declined',
	'rule.required' => 'Required',
	'rule.requires' => 'Requires :fields',
	'rule.required_if' => 'Required when :field is :values',
	'rule.required_unless' => 'Required unless :field is :values',
	'rule.required_with' => 'Required when :fields is filled in',
	'rule.required_with_all' => 'Required when all of :fields are filled in',
	'rule.required_without' => 'Required when :fields is empty',
	'rule.required_without_all' => 'Required when all of :fields are empty',
	'rule.same' => 'Must match :field',
	'rule.starts_with' => 'Must start with :compare_with',
	'rule.string' => 'Must be text',
	'rule.unique' => 'Already exists',
	'rule.uploaded_file' => 'Must be a valid uploaded file',
	'rule.uploaded_file.min_size' => 'File is too small (at least :min_size)',
	'rule.uploaded_file.max_size' => 'File is too large (at most :max_size)',
	'rule.uploaded_file.type' => 'File type must be one of: :allowed_types',
	'rule.uppercase' => 'Must be uppercase',
	'rule.url' => 'Must be a valid URL',
	'rule.uuid' => 'Must be a valid UUID',
];
