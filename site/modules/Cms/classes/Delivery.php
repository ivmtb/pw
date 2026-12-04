<?php

namespace Cms;

use ProcessWire\ApiRouterException;
use ProcessWire\Cms;
use ProcessWire\JsonApi;
use ProcessWire\JsonApiException;
use ProcessWire\Page;
use ProcessWire\PageArray;
use ProcessWire\Wire;

/**
 * Public (delivery) output of websites, pages, collection items and menus
 *
 * Used by the endpoints in api/websites/. Only published pages the current user (usually
 * guest) can view are returned. Field values come from JsonApi (same format as /api/pw/),
 * page shapes are trimmed to what a website front end needs, with "url" relative to the
 * website ("/about/team/").
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Delivery extends Wire {

	/** Most items one collection request returns */
	const maxLimit = 100;

	/** Most pages GET /pages/ returns */
	const maxPages = 2000;

	protected Cms $cms;
	protected JsonApi $jsonApi;

	public function __construct(Cms $cms, JsonApi $jsonApi) {
		parent::__construct();
		$this->cms = $cms;
		$this->jsonApi = $jsonApi;
	}

	/**
	 * Whether a page is public: published, not in the trash and viewable by the current user
	 *
	 */
	public function isPublic(Page $page): bool {
		return $page->id > 0 && !$page->isUnpublished() && !$page->isTrash() && $page->viewable(false);
	}

	/**
	 * The public website named $name, or a 404. A 400 when ?lang names a language that is not
	 * one of the website's languages (without ?lang: the default language, always allowed).
	 *
	 * @throws ApiRouterException
	 */
	public function requireWebsite(string $name): Page {
		$website = $this->cms->website($name);
		if (!$website || !$this->isPublic($website)) throw new ApiRouterException('Website not found', 404);
		$language = $this->wire()->user->language;
		$requested = $this->wire()->input->get('lang') !== null;
		$languages = $this->cms->languages($website);
		if ($requested && $language && $language->id && count($languages) && !in_array($language->name, $languages, true)) {
			throw new ApiRouterException("Language '$language->name' is not available on this website", 400);
		}
		return $website;
	}

	/**
	 * GET /websites/{site}/: settings, languages, collections and menus
	 *
	 */
	public function website(Page $website): array {
		$languages = $this->cms->languages($website);
		$collections = [];
		foreach ($this->cms->collections($website, true) as $collection) {
			if (!$this->isPublic($collection)) continue;
			$collections[] = [
				'name' => $collection->name,
				'title' => (string) $collection->getUnformatted('title'),
				'itemTemplate' => $this->cms->collectionConfig($collection)['itemTemplate'],
			];
		}
		$menus = [];
		foreach ($this->cms->menus($website, true) as $menu) {
			if (!$this->isPublic($menu)) continue;
			$menus[] = ['name' => $menu->name, 'title' => (string) $menu->getUnformatted('title')];
		}
		$data = $this->pageData($website, ['*']);
		$fields = (array) $data['fields'];
		foreach ([Cms::field_website_languages, Cms::field_page_templates] as $name) unset($fields[$name]);

		return [
			'id' => $website->id,
			'name' => $website->name,
			'title' => (string) $website->getUnformatted('title'),
			'modified' => date('c', $website->modified),
			'languages' => $languages,
			'defaultLanguage' => $languages[0] ?? null,
			'fields' => (object) $fields,
			'collections' => $collections,
			'menus' => $menus,
		];
	}

	/**
	 * A page of the website: meta, website URL and field values
	 *
	 * @param string[]|null $fields Field names, ['*'] for all, null for none
	 */
	public function page(Page $page, ?array $fields = ['*']): array {
		$data = $this->pageData($page, $fields);
		$out = [
			'id' => $page->id,
			'name' => $page->name,
			'title' => (string) $page->getUnformatted('title'),
			'template' => $page->template->name,
			'url' => $this->cms->pageUrl($page),
			'parentId' => $page->parent_id,
			'sort' => $page->sort,
			'created' => date('c', $page->created),
			'modified' => date('c', $page->modified),
			'publishedAt' => $page->published ? date('c', $page->published) : null,
		];
		if ($fields !== null) $out['fields'] = $data['fields'] ?? (object) [];
		return $out;
	}

	/**
	 * All public pages under the website's "pages", in tree order (parents before children),
	 * the home page first
	 *
	 * @param string[]|null $fields
	 * @return array[]
	 */
	public function pages(Page $website, ?array $fields = null): array {
		$root = $this->cms->pagesRoot($website);
		if (!$root || !$this->isPublic($root)) return [];
		$out = [];
		$walk = function (Page $parent) use (&$walk, &$out, $fields) {
			$children = $parent->children('include=hidden')->getArray();
			// The home page ("/") always comes first
			usort($children, fn(Page $a, Page $b) => (int) $this->cms->isHome($b) <=> (int) $this->cms->isHome($a));
			foreach ($children as $child) {
				if (count($out) >= self::maxPages) return;
				if (!$this->isPublic($child)) continue;
				$out[] = $this->page($child, $fields);
				if ($child->numChildren) $walk($child);
			}
		};
		$walk($root);
		return $out;
	}

	/**
	 * Items of a collection: {total, start, limit, items}
	 *
	 * @param array $query limit, start, sort, q, selector, fields and field filters (see PublicQuery)
	 */
	public function items(Page $collection, array $query): array {
		$config = $this->cms->collectionConfig($collection);
		if ($config['itemTemplate'] === null) throw new ApiRouterException('Collection has no item template', 404);
		$template = $this->wire()->templates->get($config['itemTemplate']);

		$selectorQuery = new PublicQuery($template);
		$this->wire($selectorQuery);
		$limit = max(1, min(self::maxLimit, (int) ($query['limit'] ?? 20)));
		$start = max(0, (int) ($query['start'] ?? 0));
		$sort = $selectorQuery->sort((string) ($query['sort'] ?? ''), $config['sort']);
		$filters = $selectorQuery->filters($query);

		$selector = "parent=$collection->id, template=$template->name, include=hidden"
			. ($filters !== '' ? ", $filters" : '')
			. ", sort=$sort, start=$start, limit=$limit";
		$found = $this->wire()->pages->find($selector);

		$fields = $this->fieldList($query['fields'] ?? null);
		$items = [];
		foreach ($found as $item) {
			if (!$this->isPublic($item)) continue;
			$items[] = $this->item($item, $fields);
		}
		return ['total' => $found->getTotal(), 'start' => $start, 'limit' => $limit, 'items' => $items];
	}

	/**
	 * One collection item: like page() without a website URL
	 *
	 * @param string[]|null $fields
	 */
	public function item(Page $item, ?array $fields = ['*']): array {
		$out = $this->page($item, $fields);
		unset($out['url']);
		return $out;
	}

	/**
	 * A menu as a tree: {name, title, items: [{id, title, type, url, pageId, newTab, children}]}
	 *
	 */
	public function menu(Page $menu): array {
		return [
			'name' => $menu->name,
			'title' => (string) $menu->getUnformatted('title'),
			'items' => $this->menuItems($menu->children('include=hidden')),
		];
	}

	/**
	 * Field names from ?fields=a,b ("*" for all, "" for none); all when not given
	 *
	 * @return string[]|null
	 */
	public function fieldList(mixed $value): ?array {
		if ($value === null) return ['*'];
		$value = trim((string) $value);
		if ($value === '') return null;
		if ($value === '*') return ['*'];
		return $this->cms->nameList($value, true);
	}

	/**
	 * @return array[]
	 */
	protected function menuItems(PageArray $children): array {
		$out = [];
		foreach ($children as $item) {
			if (!$this->isPublic($item)) continue;
			// link_type "url": the external address; "page" (or not set yet): the linked page
			$type = $this->cms->optionValues($item, Cms::field_link_type)[0] ?? null;
			$url = null;
			$pageId = null;
			if ($type !== 'url') {
				$link = $item->getUnformatted(Cms::field_link_page);
				if ($link instanceof Page && $link->id && $this->isPublic($link)) {
					$url = $this->cms->pageUrl($link);
					$pageId = $link->id;
				}
			}
			if ($url === null && $type !== 'page') {
				$external = trim((string) $item->getUnformatted(Cms::field_link_url));
				if ($external !== '') $url = $external;
			}
			$out[] = [
				'id' => $item->id,
				'title' => (string) $item->getUnformatted('title'),
				'type' => $type ?? ($pageId ? 'page' : 'url'),
				'url' => $url,
				'pageId' => $pageId,
				'newTab' => (bool) $item->getUnformatted(Cms::field_new_tab),
				'children' => $item->numChildren ? $this->menuItems($item->children('include=hidden')) : [],
			];
		}
		return $out;
	}

	/**
	 * JsonApi page data; its errors become ApiRouter errors with the same status
	 *
	 * @param string[]|null $fields
	 */
	protected function pageData(Page $page, ?array $fields): array {
		try {
			return $this->jsonApi->getPageData($page, $fields);
		} catch (JsonApiException $e) {
			throw new ApiRouterException($e->getMessage(), $e->getCode(), $e->errors ?? []);
		}
	}
}
