<?php

namespace Blueprint;

use ProcessWire\Blueprint;
use ProcessWire\Page;

/**
 * Converts blueprint_item pages to the arrays returned by the API
 *
 * Classes in classes/ use the module's namespace (Blueprint) and are autoloaded by the
 * class loader registered in Blueprint::init(): classes/ItemMapper.php → \Blueprint\ItemMapper.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class ItemMapper {

	/**
	 * @return array{id: int, title: string, summary: string, created: string}
	 *
	 */
	public static function toArray(Page $item): array {
		return [
			'id' => $item->id,
			'title' => (string) $item->getUnformatted('title'),
			'summary' => (string) $item->getUnformatted(Blueprint::field_summary),
			'created' => date('c', $item->created),
		];
	}
}
