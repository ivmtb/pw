<?php

namespace Cms;

use Abilities\AbilityException;
use ProcessWire\Cms;
use ProcessWire\JsonApi;
use ProcessWire\JsonApiException;
use ProcessWire\Mcp;
use ProcessWire\Page;
use ProcessWire\Template;
use ProcessWire\Wire;

/**
 * The website MCP server's tools (POST /api/cms/mcp/{site}/): one website, its pages,
 * collection items and menus. The ability files in ../abilities/ describe each tool and call
 * these methods.
 *
 * - Every page a tool touches must belong to the current website and to the right part of
 *   it (pages, a collection, a menu); anything else is "not_found".
 * - Reads and writes go through JsonApi (access, validation, the Cms access hooks); field
 *   values are written with the Mcp module's content tool format (files by URL…).
 * - The CMS app's rules apply: the home page can't be renamed, moved, unpublished or
 *   trashed; website settings stay with the ProcessWire admin.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class McpTools extends Wire {

	protected Cms $cms;
	protected Page $website;

	public function __construct(Cms $cms, Page $website) {
		parent::__construct();
		$this->cms = $cms;
		$this->website = $website;
	}

	// ─── Overview ─────────────────────────────────────────────────────

	/**
	 * The website: settings, languages, page templates, collections and menus
	 */
	public function website(): array {
		$templates = $this->wire()->templates;
		$label = fn(?string $name) => $name && ($t = $templates->get($name)) ? $t->getLabel() : $name;
		$collections = [];
		foreach ($this->cms->collections($this->website) as $collection) {
			$config = $this->cms->collectionConfig($collection);
			$collections[] = [
				'name' => $collection->name,
				'title' => (string) $collection->getUnformatted('title'),
				'itemTemplate' => $config['itemTemplate'],
				'itemLabel' => $label($config['itemTemplate']),
				'items' => $config['itemTemplate'] ? $collection->numChildren("template=$config[itemTemplate]") : 0,
				'sort' => $config['sort'],
			];
		}
		$menus = [];
		foreach ($this->cms->menus($this->website) as $menu) {
			$menus[] = ['name' => $menu->name, 'title' => (string) $menu->getUnformatted('title'), 'items' => $menu->numChildren(true)];
		}
		$settings = (array) ($this->pageData($this->website, ['*'])['fields'] ?? []);
		foreach ([Cms::field_website_languages, Cms::field_page_templates] as $name) unset($settings[$name]);
		return [
			'name' => $this->website->name,
			'title' => (string) $this->website->getUnformatted('title'),
			'published' => !$this->website->isUnpublished(),
			'languages' => $this->cms->languages($this->website),
			'pageTemplates' => array_map(fn($name) => ['name' => $name, 'label' => $label($name)], $this->cms->pageTemplates($this->website)),
			'collections' => $collections,
			'menus' => $menus,
			'settings' => (object) $settings,
		];
	}

	/**
	 * A template's writable fields with their input schemas (page templates, item templates
	 * of this website's collections, and menu items)
	 */
	public function describeTemplate(string $name): array {
		$template = $this->allowedTemplate($name);
		$schemas = $this->mcp()->content()->fieldInputSchemas($template);
		return [
			'name' => $template->name,
			'label' => $template->getLabel(),
			'required' => $schemas['required'],
			'fields' => (object) $schemas['fields'],
		];
	}

	// ─── Pages ────────────────────────────────────────────────────────

	/**
	 * Every page of the website in tree order, with URL and depth
	 */
	public function listPages(): array {
		$root = $this->pagesRoot();
		$out = [];
		$walk = function (Page $parent, int $depth) use (&$walk, &$out) {
			$children = $parent->children('include=unpublished, sort=sort')->getArray();
			usort($children, fn(Page $a, Page $b) => (int) $this->cms->isHome($b) <=> (int) $this->cms->isHome($a));
			foreach ($children as $page) {
				if (!$page->viewable(false)) continue;
				$out[] = [
					'id' => $page->id,
					'title' => (string) $page->getUnformatted('title'),
					'url' => $this->cms->pageUrl($page),
					'template' => $page->template->name,
					'parentId' => $page->parent_id === $this->pagesRoot()->id ? null : $page->parent_id,
					'depth' => $depth,
					'published' => !$page->isUnpublished(),
					'hidden' => $page->isHidden(),
				];
				$walk($page, $depth + 1);
			}
		};
		$walk($root, 0);
		return ['total' => count($out), 'pages' => $out];
	}

	public function getPage(int|string $ref, ?array $fields = null): array {
		return $this->shape($this->page($ref), $fields ?? ['*']);
	}

	public function createPage(array $input): array {
		$template = $this->pageTemplate((string) $input['template']);
		$parent = isset($input['parent']) && $input['parent'] !== '' && $input['parent'] !== '/' ? $this->page($input['parent']) : $this->pagesRoot();
		$data = $this->withoutKeys($input, ['template', 'parent', 'fields']) + ($input['fields'] ?? []);
		$data['parent'] = $parent->id;
		$data['published'] ??= false;
		return $this->shape($this->save($template, null, $data));
	}

	public function updatePage(array $input): array {
		$page = $this->page($input['page']);
		$this->guardHome($page, $input);
		$data = $this->withoutKeys($input, ['page', 'fields', 'template']) + ($input['fields'] ?? []);
		if (isset($input['template']) && $input['template'] !== $page->template->name) {
			$data['template'] = $this->pageTemplate((string) $input['template'])->name;
		}
		return $this->shape($this->save($page->template, $page, $data));
	}

	public function movePage(array $input): array {
		$page = $this->page($input['page']);
		$this->guardHome($page, ['parent' => true]);
		$parent = !isset($input['parent']) ? $page->parent : ($input['parent'] === '/' || $input['parent'] === 0 ? $this->pagesRoot() : $this->page($input['parent']));
		$position = (int) ($input['position'] ?? $parent->numChildren(true));
		$this->jsonApi(fn(JsonApi $api) => $api->updatePage($page, ['parent' => $parent->id, 'position' => $position]));
		return $this->shape($this->wire()->pages->getFresh($page->id), null);
	}

	public function trashPage(int|string $ref): array {
		$page = $this->page($ref);
		$this->guardHome($page, ['trash' => true]);
		$this->jsonApi(fn(JsonApi $api) => $api->trashPage($page));
		return ['id' => $page->id, 'trashed' => true];
	}

	// ─── Collections ──────────────────────────────────────────────────

	public function findItems(array $input): array {
		$collection = $this->collection((string) $input['collection']);
		$config = $this->cms->collectionConfig($collection);
		$query = [
			'template' => $config['itemTemplate'],
			'status' => 'all',
			'sort' => $input['sort'] ?? $config['sort'],
			'limit' => $input['limit'] ?? 20,
			'start' => $input['start'] ?? 0,
			'fields' => $input['fields'] ?? 'title',
		];
		if (!empty($input['q'])) $query['q'] = $input['q'];
		if (!empty($input['selector'])) $query['selector'] = $input['selector'];
		$list = $this->jsonApi(fn(JsonApi $api) => $api->findPages($query, $collection));
		$items = array_map(fn(array $item) => array_intersect_key($item, array_flip(['id', 'name', 'title', 'published', 'hidden', 'modified', 'fields'])), $list['items']);
		return ['total' => $list['total'], 'start' => $list['start'], 'limit' => $list['limit'], 'items' => $items];
	}

	public function getItem(string $collection, int|string $ref, ?array $fields = null): array {
		return $this->shape($this->item($this->collection($collection), $ref), $fields ?? ['*']);
	}

	public function createItem(array $input): array {
		$collection = $this->collection((string) $input['collection']);
		$template = $this->itemTemplate($collection);
		$data = $this->withoutKeys($input, ['collection', 'fields']) + ($input['fields'] ?? []);
		$data['parent'] = $collection->id;
		$data['published'] ??= false;
		return $this->shape($this->save($template, null, $data));
	}

	public function updateItem(array $input): array {
		$item = $this->item($this->collection((string) $input['collection']), $input['item']);
		$data = $this->withoutKeys($input, ['collection', 'item', 'fields']) + ($input['fields'] ?? []);
		return $this->shape($this->save($item->template, $item, $data));
	}

	public function trashItem(string $collection, int|string $ref): array {
		$item = $this->item($this->collection($collection), $ref);
		$this->jsonApi(fn(JsonApi $api) => $api->trashPage($item));
		return ['id' => $item->id, 'trashed' => true];
	}

	// ─── Menus ────────────────────────────────────────────────────────

	public function getMenu(string $name): array {
		$menu = $this->menu($name);
		return ['name' => $menu->name, 'title' => (string) $menu->getUnformatted('title'), 'items' => $this->menuItems($menu)];
	}

	/**
	 * Add a menu item ($input without "item") or change one ("item": its id)
	 */
	public function saveMenuItem(array $input): array {
		$menu = $this->menu((string) $input['menu']);
		$template = $this->wire()->templates->get(Cms::template_menu_item);
		$data = [];
		if (isset($input['title'])) $data['title'] = $input['title'];
		if (isset($input['newTab'])) $data[Cms::field_new_tab] = (bool) $input['newTab'];
		if (isset($input['page'])) {
			$data[Cms::field_link_type] = 'page';
			$data[Cms::field_link_page] = $this->page($input['page'])->id;
		} elseif (isset($input['url'])) {
			$data[Cms::field_link_type] = 'url';
			$data[Cms::field_link_url] = (string) $input['url'];
		}
		if (isset($input['published'])) $data['published'] = (bool) $input['published'];

		if (!empty($input['item'])) {
			$item = $this->menuItem($menu, (int) $input['item']);
			$page = $this->save($template, $item, $data);
		} else {
			if (!isset($data['title'])) throw new AbilityException('A new menu item needs a title', 'invalid_input', 422, ['title' => 'Required']);
			if (!isset($data[Cms::field_link_type])) throw new AbilityException('Give "page" or "url"', 'invalid_input', 422, ['page' => 'page or url is required']);
			$parent = !empty($input['parent']) ? $this->menuItem($menu, (int) $input['parent']) : $menu;
			$data['parent'] = $parent->id;
			$data['published'] ??= true;
			$page = $this->save($template, null, $data);
		}
		return ['id' => $page->id, 'menu' => $this->getMenu($menu->name)];
	}

	public function moveMenuItem(array $input): array {
		$menu = $this->menu((string) $input['menu']);
		$item = $this->menuItem($menu, (int) $input['item']);
		$parent = array_key_exists('parent', $input) ? ($input['parent'] ? $this->menuItem($menu, (int) $input['parent']) : $menu) : $item->parent;
		$this->jsonApi(fn(JsonApi $api) => $api->updatePage($item, ['parent' => $parent->id, 'position' => (int) ($input['position'] ?? $parent->numChildren(true))]));
		return $this->getMenu($menu->name);
	}

	public function removeMenuItem(string $menu, int $id): array {
		$m = $this->menu($menu);
		$item = $this->menuItem($m, $id);
		$this->jsonApi(fn(JsonApi $api) => $api->trashPage($item));
		return $this->getMenu($m->name);
	}

	// ─── Instructions ─────────────────────────────────────────────────

	/**
	 * Instructions for the model (initialize): what this server is and how the website is built
	 */
	public function instructions(): string {
		$site = $this->website();
		$user = $this->wire()->user;
		$lines = [
			"You manage the website \"{$site['title']}\" ({$site['name']}) as user \"$user->name\". Every tool works on this website only and with this user's permissions.",
			'The website has three parts: **pages** (a tree; the page named "home" directly at the top level is the home page "/", URLs follow the tree: /about/team/), **collections** (lists of items such as products or blog posts, each with one item template) and **menus** (nested items linking to a page or another address).',
			'Start with get_website. Before creating or changing pages or items, call describe_template for the template to learn its fields and their input format (files and images are added by public URL). Look pages up with list_pages / get_page and items with find_items before changing them.',
			'New pages and items are drafts (unpublished) unless you set "published": true. You may publish when the user asks for it or the task clearly means it. Trashed pages can be restored in the ProcessWire admin.',
			'The home page can\'t be renamed, moved, unpublished or trashed. The website\'s languages and page templates are set in the ProcessWire admin, not here.',
		];
		if (count($site['languages']) > 1) {
			$lines[] = 'Languages: ' . implode(', ', $site['languages']) . '. Text you write is saved in the default language unless a field takes an object with one value per language.';
		}
		$parts = [];
		if ($site['pageTemplates']) $parts[] = 'Page templates: ' . implode(', ', array_map(fn($t) => "$t[label] ($t[name])", $site['pageTemplates']));
		if ($site['collections']) $parts[] = 'Collections: ' . implode(', ', array_map(fn($c) => "$c[title] ($c[name], items: $c[itemLabel])", $site['collections']));
		if ($site['menus']) $parts[] = 'Menus: ' . implode(', ', array_map(fn($m) => "$m[title] ($m[name])", $site['menus']));
		if ($parts) $lines[] = implode("\n", $parts);
		return implode("\n\n", $lines);
	}

	// ─── Lookups (all scoped to the website) ──────────────────────────

	protected function pagesRoot(): Page {
		$root = $this->cms->pagesRoot($this->website);
		if (!$root) throw new AbilityException('This website has no pages container', 'not_found', 404);
		return $root;
	}

	/** A page under "pages" by URL ("/about/") or ID */
	protected function page(int|string $ref): Page {
		$root = $this->pagesRoot();
		$page = is_int($ref) || ctype_digit((string) $ref)
			? $this->wire()->pages->get((int) $ref)
			: $this->cms->pageByUrl($this->website, (string) $ref);
		if (!$page || !$page->id || !$page->parents()->has($root) || !$page->viewable(false)) {
			throw new AbilityException("No page \"$ref\" on this website", 'not_found', 404);
		}
		return $page;
	}

	protected function collection(string $name): Page {
		$collection = $this->cms->collection($this->website, $name);
		if (!$collection) throw new AbilityException("No collection \"$name\" on this website", 'not_found', 404);
		return $collection;
	}

	/** An item of the collection by ID or name */
	protected function item(Page $collection, int|string $ref): Page {
		$template = $this->itemTemplate($collection);
		$selector = is_int($ref) || ctype_digit((string) $ref) ? 'id=' . (int) $ref : 'name=' . $this->wire()->sanitizer->pageName((string) $ref);
		$item = $collection->child("template=$template->name, $selector, include=all");
		if (!$item->id || !$item->viewable(false)) throw new AbilityException("No item \"$ref\" in $collection->name", 'not_found', 404);
		return $item;
	}

	protected function menu(string $name): Page {
		$menu = $this->cms->menu($this->website, $name);
		if (!$menu) throw new AbilityException("No menu \"$name\" on this website", 'not_found', 404);
		return $menu;
	}

	protected function menuItem(Page $menu, int $id): Page {
		$item = $this->wire()->pages->get($id);
		if (!$item->id || $item->template->name !== Cms::template_menu_item || !$item->parents()->has($menu)) {
			throw new AbilityException("No item $id in menu $menu->name", 'not_found', 404);
		}
		return $item;
	}

	protected function itemTemplate(Page $collection): Template {
		$name = $this->cms->collectionConfig($collection)['itemTemplate'];
		$template = $name ? $this->wire()->templates->get($name) : null;
		if (!$template) throw new AbilityException("Collection $collection->name has no item template", 'not_found', 404);
		return $template;
	}

	/** One of the website's page templates */
	protected function pageTemplate(string $name): Template {
		if (!in_array($name, $this->cms->pageTemplates($this->website), true)) {
			throw new AbilityException("\"$name\" is not a page template of this website", 'invalid_input', 422, ['template' => 'Use one of get_website → pageTemplates']);
		}
		return $this->wire()->templates->get($name);
	}

	/** A template the website uses: page templates, collection item templates, menu items */
	protected function allowedTemplate(string $name): Template {
		$allowed = $this->cms->pageTemplates($this->website);
		foreach ($this->cms->collections($this->website) as $collection) $allowed[] = $this->cms->collectionConfig($collection)['itemTemplate'];
		$allowed[] = Cms::template_menu_item;
		if (!in_array($name, $allowed, true) || !($template = $this->wire()->templates->get($name))) {
			throw new AbilityException("\"$name\" is not a template of this website", 'not_found', 404);
		}
		return $template;
	}

	// ─── Helpers ──────────────────────────────────────────────────────

	/** The CMS app's rules for the home page */
	protected function guardHome(Page $page, array $input): void {
		if (!$this->cms->isHome($page)) return;
		if ((isset($input['name']) && $input['name'] !== $page->name) || isset($input['parent']) || isset($input['trash'])
			|| (array_key_exists('published', $input) && $input['published'] === false)) {
			throw new AbilityException('The home page can\'t be renamed, moved, unpublished or trashed', 'forbidden', 403);
		}
	}

	protected function save(Template $template, ?Page $page, array $data): Page {
		return $this->jsonApi(fn() => $this->mcp()->content()->savePage($template, $page, $data));
	}

	/** Page data for the model: JsonApi's page plus its website URL */
	protected function shape(Page $page, ?array $fields = ['*']): array {
		$data = $this->pageData($page, $fields);
		$keep = ['id', 'name', 'title', 'template', 'published', 'hidden', 'created', 'modified', 'createdBy', 'modifiedBy', 'fields'];
		$out = array_intersect_key($data, array_flip($keep));
		$url = $this->cms->pageUrl($page);
		if ($url !== null) $out = ['url' => $url] + $out;
		return $out;
	}

	protected function pageData(Page $page, ?array $fields): array {
		return $this->jsonApi(fn(JsonApi $api) => $api->getPageData($page, $fields));
	}

	protected function menuItems(Page $parent): array {
		$out = [];
		foreach ($parent->children('include=unpublished, sort=sort') as $item) {
			$type = $this->cms->optionValues($item, Cms::field_link_type)[0] ?? null;
			$link = $item->getUnformatted(Cms::field_link_page);
			$out[] = [
				'id' => $item->id,
				'title' => (string) $item->getUnformatted('title'),
				'type' => $type,
				'page' => $type !== 'url' && $link instanceof Page && $link->id ? ['id' => $link->id, 'title' => (string) $link->getUnformatted('title'), 'url' => $this->cms->pageUrl($link)] : null,
				'url' => $type === 'url' ? (string) $item->getUnformatted(Cms::field_link_url) : null,
				'newTab' => (bool) $item->getUnformatted(Cms::field_new_tab),
				'published' => !$item->isUnpublished(),
				'children' => $this->menuItems($item),
			];
		}
		return $out;
	}

	protected function withoutKeys(array $input, array $keys): array {
		return array_diff_key($input, array_flip($keys));
	}

	/**
	 * Run a JsonApi call; its errors become ability errors with the same status and field errors
	 */
	protected function jsonApi(callable $call): mixed {
		/** @var JsonApi $api */
		$api = $this->wire()->modules->get('JsonApi');
		try {
			return $call($api);
		} catch (JsonApiException $e) {
			$code = match ($e->getCode()) { 403 => 'forbidden', 404 => 'not_found', 409 => 'conflict', default => 'invalid_input' };
			throw new AbilityException($e->getMessage(), $code, $e->getCode() ?: 422, $e->errors);
		}
	}

	protected function mcp(): Mcp {
		/** @var Mcp $mcp */
		$mcp = $this->wire()->modules->get('Mcp');
		return $mcp;
	}
}
