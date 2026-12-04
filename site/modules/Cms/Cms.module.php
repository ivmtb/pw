<?php

namespace ProcessWire;

/**
 * Cms
 *
 * Multisite headless CMS: websites in the page tree (template "website" at the root), their
 * pages, collections and menus, the public delivery API for website front ends (Astro, …) and
 * the endpoints the CMS app (cms/) needs beside JsonApi. See AGENTS.md (agents) and README.md.
 *
 *   Cms.module.php      module class (this file)
 *   migrations/         reserved schema: website, website_pages, website_collection,
 *                       website_menu, website_menu_item, their fields, roles (MigrationHelper)
 *   api/                ApiRouter endpoints → /api/cms/…
 *   hooks/              access hooks → cms/… (AutoloadHooks module)
 *   classes/            PHP classes in namespace Cms
 *
 * Every other website_* template (page and item types) and the fields they use are made in
 * the ProcessWire admin, per project, never in migrations.
 *
 * Endpoints
 * ─────────────────────────────────────────────────────────────────────
 *   GET /api/cms/me/websites/                                  — websites the user manages (login)
 *   GET /api/cms/websites/{site}/                              — public: settings, collections, menus
 *   GET /api/cms/websites/{site}/pages/                        — public: all pages, or one by ?path=
 *   GET /api/cms/websites/{site}/collections/{collection}/     — public: collection items
 *   GET /api/cms/websites/{site}/collections/{collection}/{item}/ — public: one item
 *   GET /api/cms/websites/{site}/menus/{menu}/                 — public: menu tree
 *   POST /api/cms/mcp/{site}/                                  — the website's MCP server (cms-mcp-use)
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 */
class Cms extends WireData implements Module {

	/** Schema names used in code, defined in migrations/ (file name = name) */
	const template_website = 'website';
	const template_pages = 'website_pages';
	const template_collection = 'website_collection';
	const template_menu = 'website_menu';
	const template_menu_item = 'website_menu_item';
	const field_websites = 'websites';
	const field_website_languages = 'website_languages';
	const field_page_templates = 'page_templates';
	const field_item_template = 'item_template';
	const field_list_columns = 'list_columns';
	const field_list_sort = 'list_sort';
	const field_link_type = 'link_type';
	const field_link_page = 'link_page';
	const field_link_url = 'link_url';
	const field_new_tab = 'new_tab';
	const role_admin = 'website-admin';
	const role_editor = 'website-editor';
	const role_agent = 'cms-ai-agent';
	const role_user = 'cms-user';
	const permission_mcp = 'cms-mcp-use';
	/** Use the CMS app at all (role cms-user) */
	const permission_use = 'cms-use';

	/** Prefix of every website template, reserved and admin-made */
	const templatePrefix = 'website_';

	/** Templates owned by this module (migrations); all other website_* templates are content types */
	const reservedTemplates = [
		self::template_website,
		self::template_pages,
		self::template_collection,
		self::template_menu,
		self::template_menu_item,
	];

	/** Name of the page under "pages" that is the website's home page (URL "/") */
	const homeName = 'home';

	/** Public website API, added to Auth's public paths on install */
	const publicPath = '/api/cms/websites/';

	public static function getModuleInfo(): array {
		return [
			'title' => 'CMS',
			'version' => 100,
			'summary' => 'Multisite headless CMS: websites, pages, collections, menus and their public API',
			'author' => 'Ivan Milincic',
			'icon' => 'globe',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'RockMigrations', 'MigrationHelper', 'ApiRouter', 'AutoloadHooks', 'JsonApi'],
			// Optional: Mcp + Abilities for the websites' MCP servers (abilities/, api/mcp/)
		];
	}

	public function init(): void {
		// classes/Foo.php → \Cms\Foo
		$this->wire()->classLoader->addNamespace('Cms', __DIR__ . '/classes');
	}

	/**
	 * Install: make the public website API reachable without a login
	 *
	 */
	public function ___install(): void {
		$this->addPublicPath();
		$this->syncOptions();
	}

	/**
	 * Add /api/cms/websites/ to the Auth module's public paths (exempt from "Require Login")
	 *
	 * Does nothing when it is already covered. Uninstalling leaves the setting as it is.
	 *
	 * @return bool Whether the setting was changed
	 *
	 */
	public function addPublicPath(): bool {
		$modules = $this->wire()->modules;
		/** @var Auth $auth */
		$auth = $modules->get('Auth');
		if (!$auth || $auth->isPublicPath(self::publicPath)) return false;
		$paths = trim((string) ($modules->getConfig('Auth', 'publicPaths') ?? ''));
		$modules->saveConfig('Auth', 'publicPaths', ltrim("$paths\n" . self::publicPath));
		$auth->set('publicPaths', ltrim("$paths\n" . self::publicPath));
		$this->message(sprintf($this->_('Added %s to the Auth module\'s public paths.'), self::publicPath));
		return true;
	}

	/* ─── Websites ─────────────────────────────────────────────────── */

	/**
	 * All websites (published or not), sorted as in the page tree
	 *
	 * @return PageArray
	 *
	 */
	public function websites(): PageArray {
		return $this->wire()->pages->find('template=' . self::template_website . ', include=all, sort=sort');
	}

	/**
	 * A website by name (or ID), or null. Includes unpublished websites: callers check status.
	 *
	 * @param string|int $name
	 * @return Page|null
	 *
	 */
	public function website(string|int $name): ?Page {
		$sanitizer = $this->wire()->sanitizer;
		$selector = ctype_digit((string) $name) ? 'id=' . (int) $name : 'name=' . $sanitizer->pageName((string) $name);
		$page = $this->wire()->pages->get('template=' . self::template_website . ", $selector, include=all");
		return $page->id ? $page : null;
	}

	/**
	 * The website a page belongs to (the page itself when it is a website), or null
	 *
	 * @param Page $page
	 * @return Page|null
	 *
	 */
	public function websiteOf(Page $page): ?Page {
		if (!$page->id) return null;
		if ($page->template->name === self::template_website) return $page;
		$root = $page->rootParent();
		return $root->id && $root->template->name === self::template_website ? $root : null;
	}

	/**
	 * Websites the user may manage in the CMS: all for superusers, otherwise the user's
	 * "websites" field, and only with the website-admin or website-editor role
	 *
	 * - Unpublished websites are left out for everyone (they don't show up in the CMS app).
	 * - Hidden websites are for superusers only.
	 *
	 * The access hooks use this list too, so other users can't change pages of an unpublished
	 * or hidden website. The ProcessWire admin is not affected for superusers.
	 *
	 * @param User|null $user Current user when null
	 * @return PageArray
	 *
	 */
	public function websitesFor(?User $user = null): PageArray {
		$user ??= $this->wire()->user;
		$out = $this->wire()->pages->newPageArray();
		$superuser = $user->isSuperuser();
		if ($superuser) {
			$candidates = $this->websites();
		} else {
			if (!$this->hasCmsRole($user)) return $out;
			$value = $user->hasField(self::field_websites) ? $user->getUnformatted(self::field_websites) : null;
			if (!$value instanceof PageArray) return $out;
			$candidates = $value;
		}
		foreach ($candidates as $website) {
			if ($website->template->name !== self::template_website || $website->isUnpublished()) continue;
			if ($website->isHidden() && !$superuser) continue;
			$out->add($website);
		}
		return $out;
	}

	/**
	 * The user's CMS role on a website: "admin", "editor" or null (no access)
	 *
	 * Superusers are "admin" everywhere.
	 *
	 * @param Page $website
	 * @param User|null $user
	 * @return string|null
	 *
	 */
	public function roleOn(Page $website, ?User $user = null): ?string {
		$user ??= $this->wire()->user;
		if ($user->isSuperuser()) return 'admin';
		if (!$this->websitesFor($user)->has($website)) return null;
		if ($user->hasRole(self::role_admin)) return 'admin';
		return $user->hasRole(self::role_editor) ? 'editor' : null;
	}

	/**
	 * Whether the user has one of the CMS roles
	 *
	 */
	public function hasCmsRole(User $user): bool {
		return $user->hasRole(self::role_admin) || $user->hasRole(self::role_editor);
	}

	/* ─── Parts of a website ───────────────────────────────────────── */

	/**
	 * The website's "pages" container (template website_pages), or null
	 *
	 */
	public function pagesRoot(Page $website): ?Page {
		$page = $website->child('template=' . self::template_pages . ', include=all');
		return $page->id ? $page : null;
	}

	/**
	 * The website's collections (template website_collection, direct children)
	 *
	 */
	public function collections(Page $website, bool $publishedOnly = false): PageArray {
		return $website->children('template=' . self::template_collection . ', ' . $this->includeSelector($publishedOnly));
	}

	/**
	 * A collection of the website by name or ID, or null
	 *
	 */
	public function collection(Page $website, string|int $name, bool $publishedOnly = false): ?Page {
		return $this->childByNameOrId($website, self::template_collection, $name, $publishedOnly);
	}

	/**
	 * The website's menus (template website_menu, direct children)
	 *
	 */
	public function menus(Page $website, bool $publishedOnly = false): PageArray {
		return $website->children('template=' . self::template_menu . ', ' . $this->includeSelector($publishedOnly));
	}

	/**
	 * A menu of the website by name or ID, or null
	 *
	 */
	public function menu(Page $website, string|int $name, bool $publishedOnly = false): ?Page {
		return $this->childByNameOrId($website, self::template_menu, $name, $publishedOnly);
	}

	/* ─── Settings ─────────────────────────────────────────────────── */

	/**
	 * Language names the website uses, default first
	 *
	 * From the website's "website_languages" field (checked languages), limited to installed
	 * languages, in the site's order (its default language first). None checked: every
	 * installed language. No LanguageSupport: [].
	 *
	 * @return string[]
	 *
	 */
	public function languages(Page $website): array {
		$languages = $this->wire()->languages;
		if (!$languages) return [];
		$installed = array_column($this->languageOptions(), 'value');
		$wanted = $this->optionValues($website, self::field_website_languages);
		if (!count($wanted)) return $installed;
		return array_values(array_filter($installed, fn($name) => in_array($name, $wanted, true)));
	}

	/**
	 * Templates the CMS offers for new pages under "pages"
	 *
	 * From the website's "page_templates" field (checked templates). None checked: every
	 * website_* template that is not reserved and not used as a collection's item template.
	 *
	 * @return string[]
	 *
	 */
	public function pageTemplates(Page $website): array {
		$wanted = $this->optionValues($website, self::field_page_templates);
		if (count($wanted)) return array_values(array_filter($wanted, fn($name) => $this->isContentTemplate($name)));

		$itemTemplates = [];
		foreach ($this->collections($website) as $collection) {
			$itemTemplates[] = $this->collectionConfig($collection)['itemTemplate'];
		}
		$out = [];
		foreach ($this->wire()->templates as $template) {
			if (!$this->isContentTemplate($template->name)) continue;
			if (in_array($template->name, $itemTemplates, true)) continue;
			$out[] = $template->name;
		}
		sort($out);
		return $out;
	}

	/**
	 * A collection's settings: item template, list columns and default sort
	 *
	 * @return array{itemTemplate: string|null, columns: string[], sort: string}
	 *
	 */
	public function collectionConfig(Page $collection): array {
		$template = $this->optionValues($collection, self::field_item_template)[0] ?? '';
		$sort = trim((string) $collection->getUnformatted(self::field_list_sort));
		$columns = $this->nameList((string) $collection->getUnformatted(self::field_list_columns), true);
		return [
			'itemTemplate' => $template !== '' && $this->isContentTemplate($template) ? $template : null,
			'columns' => count($columns) ? $columns : ['title'],
			'sort' => $sort !== '' && preg_match('/^-?[a-z_][a-z0-9_.]*(,\s*-?[a-z_][a-z0-9_.]*)*$/i', $sort) ? $sort : 'sort',
		];
	}

	/**
	 * Whether a template name is a content template made in the admin: website_* and not reserved
	 *
	 */
	public function isContentTemplate(string $name): bool {
		if (!str_starts_with($name, self::templatePrefix) || in_array($name, self::reservedTemplates, true)) return false;
		return (bool) $this->wire()->templates->get($name);
	}

	/**
	 * Values of an options field on a page (option "value", e.g. a language or template name)
	 *
	 * @return string[]
	 *
	 */
	public function optionValues(Page $page, string $field): array {
		if (!$page->template->hasField($field)) return [];
		$value = $page->getUnformatted($field);
		$out = [];
		if ($value instanceof SelectableOptionArray) {
			foreach ($value as $option) {
				$name = (string) ($option->value !== '' ? $option->value : $option->title);
				if ($name !== '') $out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Options for website_languages: every installed language, the default first
	 *
	 * @return array<int, array{value: string, title: string}>
	 *
	 */
	public function languageOptions(): array {
		$languages = $this->wire()->languages;
		if (!$languages) return [];
		$out = [];
		foreach ($languages as $language) {
			/** @var Language $language */
			$item = ['value' => $language->name, 'title' => (string) $language->getUnformatted('title') ?: $language->name];
			if ($language->isDefault()) array_unshift($out, $item);
			else $out[] = $item;
		}
		return $out;
	}

	/**
	 * Options for page_templates and item_template: every content template (website_*, not
	 * reserved), by name
	 *
	 * @return array<int, array{value: string, title: string}>
	 *
	 */
	public function templateOptions(): array {
		$out = [];
		foreach ($this->wire()->templates as $template) {
			if (!$this->isContentTemplate($template->name)) continue;
			$label = (string) $template->label;
			$out[$template->name] = ['value' => $template->name, 'title' => $label !== '' ? "$label ($template->name)" : $template->name];
		}
		ksort($out);
		return array_values($out);
	}

	/**
	 * Bring the options of website_languages, page_templates and item_template in line with the
	 * installed languages and website_* templates
	 *
	 * An option keeps its ID while its value (name) exists, so saved choices survive; options of
	 * deleted languages or templates are removed, and so are pages' choices of them. Writes only
	 * when something changed. Called by migrations (afterData.php), on install and by
	 * hooks/sync-options.php.
	 *
	 */
	public function syncOptions(): void {
		$this->setFieldOptions(self::field_website_languages, $this->languageOptions());
		$templates = $this->templateOptions();
		$this->setFieldOptions(self::field_page_templates, $templates);
		$this->setFieldOptions(self::field_item_template, $templates);
	}

	/**
	 * @param array<int, array{value: string, title: string}> $wanted
	 */
	protected function setFieldOptions(string $name, array $wanted): void {
		$field = $this->wire()->fields->get($name);
		if (!$field || !$field->type instanceof FieldtypeOptions) return;
		/** @var FieldtypeOptions $fieldtype */
		$fieldtype = $field->type;
		$manager = $fieldtype->manager;
		$existing = [];
		$current = [];
		foreach ($manager->getOptions($field) as $option) {
			$existing[(string) $option->value] = (int) $option->id;
			$current[] = $option->value . '|' . $option->title;
		}
		if ($current === array_map(fn($o) => $o['value'] . '|' . $o['title'], $wanted)) return;
		// Removed first: setOptions() deletes nothing in a call that also adds options
		$keep = array_column($wanted, 'value');
		$removed = array_values(array_diff_key($existing, array_flip($keep)));
		if (count($removed)) $manager->deleteOptionsByID($field, $removed);
		$options = [];
		foreach ($wanted as $o) {
			$options[] = $manager->arrayToOption(['id' => $existing[$o['value']] ?? 0, 'value' => $o['value'], 'title' => $o['title']]);
		}
		$manager->setOptions($field, $options, false);
	}

	/* ─── URLs ─────────────────────────────────────────────────────── */

	/**
	 * A page's URL on the website, relative to its "pages" container
	 *
	 * /acme/pages/about/team/ → /about/team/; the page named "home" directly under "pages" → /.
	 * Null for pages outside a website's "pages".
	 *
	 */
	public function pageUrl(Page $page): ?string {
		$website = $this->websiteOf($page);
		$root = $website ? $this->pagesRoot($website) : null;
		if (!$root || !$page->parents()->has($root)) return null;
		if ($page->parent_id === $root->id && $page->name === self::homeName) return '/';
		return '/' . substr($page->path(), strlen($root->path()));
	}

	/**
	 * Whether a page is a website's home page: the page named "home" directly under "pages"
	 * (URL "/"). Public page lists put it first. The CMS app keeps it from being renamed,
	 * moved, unpublished or deleted; Core doesn't, so the ProcessWire admin has full control.
	 *
	 */
	public function isHome(Page $page): bool {
		if ($page->name !== self::homeName || !$page->parent->id) return false;
		return $page->parent->template->name === self::template_pages;
	}

	/**
	 * The page at a website URL ("/", "/about/team/"), or null. Does not check status or access.
	 *
	 */
	public function pageByUrl(Page $website, string $url): ?Page {
		$root = $this->pagesRoot($website);
		if (!$root) return null;
		$sanitizer = $this->wire()->sanitizer;
		$parts = array_values(array_filter(explode('/', $url), fn($part) => $part !== ''));
		if (!count($parts)) $parts = [self::homeName];
		$path = $root->path();
		foreach ($parts as $part) {
			$name = $sanitizer->pageName($part);
			if ($name === '' || $name !== $part) return null;
			$path .= "$name/";
		}
		$page = $this->wire()->pages->get($path); // only page-name characters: safe as a path
		return $page->id ? $page : null;
	}

	/* ─── Access (used by the hooks in hooks/) ─────────────────────── */

	/**
	 * Whether the CMS denies the user changes to a page inside a website
	 *
	 * True when the user has a CMS role and the page belongs to a website that is not in the
	 * user's "websites" field, or the page is the website page itself and the user is not a
	 * website-admin. False when the CMS has no objection (superusers, pages outside websites,
	 * users without a CMS role): ProcessWire's own answer stands. Never widens access.
	 *
	 */
	public function denies(Page $page, ?User $user = null): bool {
		$user ??= $this->wire()->user;
		if ($user->isSuperuser()) return false;
		$website = $this->websiteOf($page);
		if (!$website) return false;
		$role = $this->roleOn($website, $user);
		if ($role === null) return $this->hasCmsRole($user);
		return $page->id === $website->id && $role !== 'admin';
	}

	/**
	 * Whether a page of $template may be added under $parent, by the CMS's structure rules
	 *
	 * - website: website_pages (one), website_collection, website_menu
	 * - under "pages": the website's page templates (pageTemplates())
	 * - website_collection: its item template only
	 * - website_menu and website_menu_item: website_menu_item
	 *
	 * Null when the CMS has no rule for $parent (outside websites).
	 *
	 */
	public function allowsChild(Page $parent, Template $template): ?bool {
		$website = $this->websiteOf($parent);
		if (!$website) return null;
		$name = $template->name;
		switch ($parent->template->name) {
			case self::template_website:
				if ($name === self::template_pages) return $this->pagesRoot($website) === null;
				return in_array($name, [self::template_collection, self::template_menu], true);
			case self::template_collection:
				return $name === $this->collectionConfig($parent)['itemTemplate'];
			case self::template_menu:
			case self::template_menu_item:
				return $name === self::template_menu_item;
		}
		$root = $this->pagesRoot($website);
		if ($root && ($parent->id === $root->id || $parent->parents()->has($root))) {
			return in_array($name, $this->pageTemplates($website), true);
		}
		return null;
	}

	/**
	 * Public output for the delivery endpoints (api/websites/)
	 *
	 */
	public function delivery(): \Cms\Delivery {
		/** @var JsonApi $jsonApi */
		$jsonApi = $this->wire()->modules->get('JsonApi');
		return $this->wire(new \Cms\Delivery($this, $jsonApi));
	}

	/* ─── MCP: one server per website ──────────────────────────────── */

	/** The website of the current MCP request (set by api/mcp/[site].post.php) */
	protected ?Page $mcpWebsite = null;

	/**
	 * The MCP server of a website: its own tools (abilities with mcp server "cms"), for users
	 * with cms-mcp-use, instructions describing this website
	 *
	 */
	public function mcpServer(Page $website): \Mcp\Server {
		$this->mcpWebsite = $website;
		return new \Mcp\Server(
			"cms:$website->name",
			self::permission_mcp,
			(string) $website->getUnformatted('title') ?: $website->name,
			fn() => $this->mcpTools()->instructions(),
			fn(\Abilities\Ability $ability) => \Mcp\Server::of($ability) === 'cms',
		);
	}

	/**
	 * The current website's MCP tools; an error outside a website MCP request (the cms/…
	 * abilities can't run through /api/abilities/ or the system server)
	 *
	 */
	public function mcpTools(): \Cms\McpTools {
		if (!$this->mcpWebsite) {
			throw new \Abilities\AbilityException('Website tools run only through a website\'s MCP server (/api/cms/mcp/{site}/)', 'forbidden', 403);
		}
		return $this->wire(new \Cms\McpTools($this, $this->mcpWebsite));
	}

	/* ─── Helpers ──────────────────────────────────────────────────── */

	/**
	 * "a, b c" → ['a', 'b', 'c'] (names only, no duplicates)
	 *
	 * @return string[]
	 *
	 */
	public function nameList(string $value, bool $fieldNames = false): array {
		$sanitizer = $this->wire()->sanitizer;
		$out = [];
		foreach (preg_split('/[\s,|]+/', $value) as $name) {
			$name = $fieldNames ? $sanitizer->fieldName($name) : $sanitizer->name($name);
			if ($name !== '' && !in_array($name, $out, true)) $out[] = $name;
		}
		return $out;
	}

	protected function includeSelector(bool $publishedOnly): string {
		return $publishedOnly ? 'include=hidden' : 'include=all';
	}

	protected function childByNameOrId(Page $parent, string $template, string|int $name, bool $publishedOnly): ?Page {
		$selector = ctype_digit((string) $name)
			? 'id=' . (int) $name
			: 'name=' . $this->wire()->sanitizer->pageName((string) $name);
		$page = $parent->child("template=$template, $selector, " . $this->includeSelector($publishedOnly));
		return $page->id ? $page : null;
	}
}
