<?php

namespace ProcessWire;

/**
 * Auth config migration hook: add the API key field to every user template
 *
 * Runs on every migration, so it is idempotent.
 */

$rm = rockmigrations();

foreach (wire()->config->userTemplateIDs as $id) {
	$template = wire()->templates->get((int) $id);
	if ($template) $rm->addFieldToTemplate('auth_api_key', $template);
}
