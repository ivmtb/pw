<?php

namespace ProcessWire;

/**
 * PageActivityLog
 *
 * Activity log for any page: notes written by users and messages added by code, stored as
 * hidden child pages (template activity_entry) of the page they belong to. Entries
 * are only added on demand, never on page saves, never edited, and deleted only by superusers.
 *
 *   PageActivityLog.module.php   module class (this file)
 *   migrations/                  schema (MigrationHelper): message field, entry template,
 *                                view/add permissions
 *   api/                         ApiRouter endpoints → /api/page-activity-log/…
 *   hooks/                       Page::addActivity(), Page::activities(), delete with the page
 *
 * Endpoints
 * ─────────────────────────────────────────────────────────────────────
 *   GET  /api/page-activity-log/{id}/  — activity log of page {id}, newest first
 *   POST /api/page-activity-log/{id}/  — add a note to page {id}
 *   DELETE /api/page-activity-log/{id}/{entry}/  — delete an entry (superusers only)
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @method array entryToArray(Page $entry) API data of one entry (hookable, e.g. to add the user's full name)
 *
 */
class PageActivityLog extends WireData implements Module {

	/** Schema names, defined in migrations/ */
	const field_message = 'message';
	const template_entry = 'activity_entry';
	const permission_view = 'activity-log-view';
	const permission_add = 'activity-log-add';

	/** Default and maximum number of entries per request in find() */
	const defaultLimit = 25;
	const maxLimit = 100;

	public static function getModuleInfo(): array {
		return [
			'title' => 'PageActivityLog',
			'version' => 101,
			'summary' => 'Activity log for any page: notes and messages stored as child pages',
			'author' => 'Ivan Milincic',
			'icon' => 'history',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'RockMigrations', 'MigrationHelper', 'ApiRouter', 'Validation'],
		];
	}

	public function init(): void {
		// classes/Foo.php → \PageActivityLog\Foo
		$this->wire()->classLoader->addNamespace('PageActivityLog', __DIR__ . '/classes');
	}

	/**
	 * Add an entry to the activity log of a page
	 *
	 * The current user is recorded as its author. No access check: callers (endpoints,
	 * other modules) decide who may add entries.
	 *
	 * @param Page $page Page the entry belongs to (any template except an entry)
	 * @param string $message Text of the entry
	 * @return Page The new entry
	 * @throws WireException When the page can't have entries or the message is empty
	 *
	 */
	public function add(Page $page, string $message): Page {
		if (!$this->canHaveLog($page)) throw new WireException("Page $page->id can't have an activity log");
		$message = trim($message);
		if ($message === '') throw new WireException('Activity message is empty');

		$pages = $this->wire()->pages;
		$entry = $pages->newPage(['template' => self::template_entry, 'parent' => $page]);
		$entry->name = 'activity-' . date('Ymd-His');
		$entry->addStatus(Page::statusHidden);
		$entry->set(self::field_message, $message);
		$pages->save($entry, ['adjustName' => true]);
		// Reload: a new page object doesn't get the created date the database assigned
		return $pages->getFresh($entry->id);
	}

	/**
	 * Find the activity log entries of a page, newest first
	 *
	 * Returns every entry regardless of access: callers check it.
	 *
	 * @param Page $page
	 * @param int $limit Entries per page, 1 to maxLimit
	 * @param int $start Offset
	 * @return PageArray With getTotal() for pagination
	 *
	 */
	public function find(Page $page, int $limit = self::defaultLimit, int $start = 0): PageArray {
		$limit = max(1, min(self::maxLimit, $limit));
		$start = max(0, $start);
		return $this->wire()->pages->find(
			'parent_id=' . $page->id . ', template=' . self::template_entry .
			", include=hidden, check_access=0, sort=-created, sort=-id, start=$start, limit=$limit"
		);
	}

	/**
	 * Whether entries can be added to this page
	 *
	 * @param Page $page
	 * @return bool False for a NullPage, an entry, the trash or pages in it
	 *
	 */
	public function canHaveLog(Page $page): bool {
		if (!$page->id) return false;
		if ($page->template->name === self::template_entry) return false;
		if ($page->isTrash() || $page->id === (int) $this->wire()->config->trashPageID) return false;
		return true;
	}

	/**
	 * Get one entry of a page
	 *
	 * @param Page $page
	 * @param int $entryId
	 * @return Page The entry, or a NullPage when it doesn't exist or belongs to another page
	 *
	 */
	public function getEntry(Page $page, int $entryId): Page {
		$pages = $this->wire()->pages;
		if (!$page->id || $entryId <= 0) return $pages->newNullPage();
		return $pages->get("id=$entryId, parent_id=$page->id, template=" . self::template_entry . ', include=hidden, check_access=0');
	}

	/**
	 * Delete one entry permanently (not to the trash)
	 *
	 * No access check: the endpoint allows it to superusers only.
	 *
	 * @param Page $entry
	 * @throws WireException When the page is not an entry
	 *
	 */
	public function deleteEntry(Page $entry): void {
		if (!$entry->id || $entry->template->name !== self::template_entry) throw new WireException('Not an activity entry');
		$this->wire()->pages->delete($entry);
	}

	/**
	 * Delete the entries of a page
	 *
	 * @param Page $page
	 * @return int Number of entries deleted
	 *
	 */
	public function deleteAll(Page $page): int {
		$pages = $this->wire()->pages;
		$entries = $pages->find('parent_id=' . $page->id . ', template=' . self::template_entry . ', include=all, check_access=0');
		foreach ($entries as $entry) $pages->delete($entry);
		return $entries->count();
	}

	/**
	 * API data of one entry
	 *
	 * Hook after it to add data, e.g. the author's full name from a field on the user template.
	 *
	 * @param Page $entry
	 * @return array{id: int, message: string, created: string, createdUser: array{id: int, name: string}}
	 *
	 */
	public function ___entryToArray(Page $entry): array {
		$author = $entry->createdUser;
		return [
			'id' => $entry->id,
			'message' => (string) $entry->getUnformatted(self::field_message),
			'created' => date('c', $entry->created),
			'createdUser' => ['id' => (int) $author->id, 'name' => (string) $author->name],
		];
	}
}
