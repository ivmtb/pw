# AutoloadHooks

Attaches ProcessWire hooks defined in files, one hook per file. Put hooks here instead of in
`site/init.php`, `site/ready.php` or a module's `init()`/`ready()`.

## Where hooks live

| Folder | Hook id | Notes |
|---|---|---|
| `site/modules/{Module}/hooks/` | `{module-name}/{file}` | Installed site modules only. `ProjectTracking` → `project-tracking`. The module does **not** need to be autoload |
| `site/hooks/` | `site/{file}` | Site-wide hooks |

- `hooks/pages-saved.php` → `site/pages-saved`. Subfolders join with `-`: `hooks/pages/saved.php` → `site/pages-saved`.
- Files and folders starting with `_` or `.` are skipped (use them for shared helpers).
- Name files after what the hook does, in kebab-case (`log-new-items.php`, not `pages-added.php`).
- Order: module folders (alphabetically), then `site/hooks/`; files alphabetically within a folder.
  At equal priority, site hooks run after module hooks. Use `priority` when order matters.

## Discovery and cache

- Hook files are discovered on **Modules → Refresh**, on module install/uninstall and when the
  settings page is opened. The definitions (without handlers) are cached in `$cache`
  (`AutoloadHooks.hooks`).
- Each request attaches every hook from the cache with a small wrapper. A hook file is included
  only when its hook first fires in that request, so many hooks cost little.
- After adding, renaming or deleting a hook file, or changing `hook`, `type`, `priority` or
  `when`: **refresh modules** (`$modules->refresh()`), or the change is not picked up. Changes
  inside `handler` apply at once. A cached hook whose file is gone or whose definition changed
  clears the cache, so the next request rediscovers (logged to `errors` / `autoload-hooks`).
- With `$config->debug` on, files are discovered on every request: everything applies at once,
  and invalid files throw.

## File format

```php
<?php

namespace ProcessWire;

/**
 * Hook: site/notify-on-publish
 *
 * One or two lines on what the hook does and why.
 */

return [
	'hook' => 'Pages::published(template=article)',  // required: string, CSV or array of strings
	'handler' => function (HookEvent $event) {      // required: any callable
		$page = $event->arguments(0);
		// ...
	},
	'type' => 'after',     // before | after | method | property   (default after)
	'priority' => 100,     // int|float, lower runs first           (default 100)
	'when' => 'init',      // init | ready: when to attach the hook (default init)
];
```

- `hook` is anything `$wire->addHook*()` accepts: `Class::method`, conditional hooks
  (`Pages::saved(template=article)`, `Page(template=article)::changed(title)`), CSV or an array.
- `type`: `method` adds a new method (`Page::summaryText`) or a **URL hook**
  (`'hook' => '/.well-known/thing'`, see the Oauth module); the handler's return value is
  passed on (a URL hook answers with it: array → JSON, false → 404). `property` adds a property
  (`Page::wordCount`). Both are hooked with `$wire->addHookMethod()` / `addHookProperty()`.
- `when`: `init` (default) attaches during module init, before `site/init.php`. Use `ready` only
  when the hook's own setup needs the ready state; a handler can always check
  `$event->wire()->page` etc. at run time.
- Unknown keys and invalid values are errors: the file is skipped and logged to the `errors` log,
  and with `$config->debug` on the request throws so mistakes show up at once.
- The file is included in its own scope with the API variables (`$pages`, `$config`, …) and no
  `$this`, at discovery and when its hook first fires. Keep top-level code to the `return`:
  values computed there (`hook`, `type`, …) are cached until the next refresh.
- Module constants work at top level (`Blueprint::template_item`): the class loader includes the
  module file. A module's `classes/` namespace is registered only in its `init()`, so inside the
  handler get the module first (`$event->wire()->modules->get('Blueprint')`) before using
  `\Blueprint\…` classes.

## Rules

- Headless site: no `Page::render` or markup hooks.
- Access control belongs in roles, permissions and template access, not in hooks.
- Keep handlers short. Put logic in module methods or classes and call them from the handler.
- Module hooks are for what the module owns. Site-wide behaviour goes in `site/hooks/`.

## PHP API

```php
/** @var AutoloadHooks $autoloadHooks */
$autoloadHooks = $modules->get('AutoloadHooks');
$autoloadHooks->getAll();        // id => ['id', 'hook' => [], 'type', 'priority', 'when', 'file' (relative to root), 'module']
$autoloadHooks->getHandler($id);  // the file's handler (includes the file), or null
$autoloadHooks->refresh();        // rediscover now and re-cache; returns getAll()
$autoloadHooks->clearCache();     // rediscover on the next request
$wire->removeHook($autoloadHooks->getAttachedId('site/notify-on-publish'));  // detach one
```

Hookable: `AutoloadHooks::getSources` (add folders: `['dir', 'namespace', 'module']`) and
`AutoloadHooks::discover` (change or remove definitions before they are cached; each must keep
its `file`, since handlers are loaded from it). Both run only when the cache is rebuilt. To add a
hook in code, use `$wire->addHook*()` directly.

**Modules → Configure → AutoloadHooks** rediscovers and lists every hook with its id, type, priority, stage and file.

## Examples

Full example with every key: `README.md` → All settings.


`site/modules/Blueprint/hooks/log-new-items.php` (`blueprint/log-new-items`) writes to the
`blueprint` log when a `blueprint_item` page is added.
