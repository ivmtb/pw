<?php

namespace Abilities;

use ProcessWire\WireException;

/**
 * Error from running an ability
 *
 * Adapters map it to their own format: REST uses `status` as the HTTP status, MCP returns
 * a tool result with isError so the model can correct its input.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class AbilityException extends WireException {

	/** Machine-readable error: not_found, unauthenticated, forbidden, invalid_input, invalid_output, failed */
	public string $error;

	/** HTTP status for REST adapters */
	public int $status;

	/** Details keyed by input path ("title", "items.0.id") => message */
	public array $errors;

	public function __construct(string $message, string $error = 'failed', int $status = 500, array $errors = []) {
		parent::__construct($message, $status);
		$this->error  = $error;
		$this->status = $status;
		$this->errors = $errors;
	}

	public function toArray(): array {
		$data = ['error' => $this->error, 'message' => $this->getMessage()];
		if ($this->errors) $data['errors'] = $this->errors;
		return $data;
	}
}
