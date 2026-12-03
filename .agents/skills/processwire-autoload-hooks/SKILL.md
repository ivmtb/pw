---
name: processwire-autoload-hooks
description: Workflows for the AutoloadHooks module (site/modules/AutoloadHooks) that attaches ProcessWire hooks defined as files, one per file, in site/hooks/ or a site module's hooks/ folder. Use when adding, changing or removing a hook (before/after a method, a new Page method or property, a conditional hook such as Pages::saved(template=…)), moving hooks out of site/init.php, site/ready.php or a module's init()/ready(), giving a non-autoload module a hook, or when a hook doesn't fire, fires twice or a change to a hook file isn't picked up.
---

# ProcessWire hook files (AutoloadHooks)

## Source of truth

- `site/modules/AutoloadHooks/AGENTS.md`: folders, ids, file format, cache, PHP API.
- `site/modules/AutoloadHooks/README.md` → "All settings": a full example with every key.
- `site/modules/Blueprint/hooks/log-new-items.php`: a working example in a module.
- Hook API (`HookEvent`, conditional hooks, priorities): `wire/core/WireHooks/API.md`.

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **Every hook is a file.** `site/hooks/{name}.php` for site-wide behaviour, or
  `site/modules/{Module}/hooks/{name}.php` for what a module owns. Don't add hooks to
  `site/init.php`, `site/ready.php` or a module's `init()`/`ready()`. A module with hooks stays
  `'autoload' => false`: its hooks are attached while it is installed.
- **One hook per file**, named after what it does in kebab-case (`notify-on-publish.php`, not
  `pages-published.php`). Id: `site/{name}` or `{module-kebab}/{name}`; subfolders join with `-`.
  Files and folders starting with `_` or `.` are never loaded (helpers).
- **Headless:** no `Page::render`, markup or front-end hooks. **Access control** belongs in roles,
  permissions and template access (`processwire-auth`), not in hooks.
- **Thin handlers.** Put logic in module methods or `classes/` and call them from the handler.
- **Refresh after changing what is cached** (see 3).

## 1. Add a hook

1. **Pick the place and name** (rules above).
2. **Write the file:**

```php
<?php

namespace ProcessWire;

/**
 * Hook: site/notify-on-publish
 *
 * What the hook does and why, in one or two lines.
 */

return [
	'hook' => 'Pages::published(template=article)',
	'handler' => function (HookEvent $event) {
		/** @var Page $page */
		$page = $event->arguments(0);
		// ...
	},
	// optional: 'type' => 'after', 'priority' => 100, 'when' => 'init'
];
```

3. **Refresh modules** so it is discovered: `echo '$modules->refresh();' | php index.php --at-stdin`
   (prefix `ddev exec` in ddev). Not needed while `$config->debug` is on.
4. **Check it is registered:** Modules → Configure → AutoloadHooks lists every hook, or
   `print_r(array_keys($modules->get('AutoloadHooks')->refresh()));`. An invalid file throws in
   debug mode and is otherwise skipped and logged to `errors`.
5. **Test it** (see 4).

### Choosing the keys

| Want | `hook` | `type` |
|---|---|---|
| React after something happened | `Pages::saved`, `Pages::added`, `Pages::published`, `Pages::trashed`, … | `after` (default) |
| Change arguments or stop a call | `Pages::saveReady`, `Pages::save` (`$event->replace = true` to skip it) | `before` |
| Only some pages | `Pages::saved(template=article)` (first argument) or `Page(template=article)::changed(title)` (object) | |
| Several methods, one handler | `['Pages::saved', 'Pages::deleted']` or `'Pages::saved, Pages::deleted'` | |
| New method `$page->summaryText()` | `Page::summaryText` (or `Page(template=article)::summaryText`) | `method` |
| New property `$page->readingTime` | `Page::readingTime` | `property` |

- `priority`: lower runs first (default 100). Use it when two hooks on the same method depend on
  their order; at equal priority, module hooks run before site hooks.
- `when`: `init` (default) is right for almost everything. Use `ready` only if attaching must wait
  for the ready state; a handler can always read `$event->wire()->page` etc. when it runs.
- Use module constants for names: `'Pages::saved(template=' . Shop::template_order . ')'`.
- A module's `classes/` namespace is registered in its `init()`. In a handler that uses
  `\MyModule\…` classes, load the module first: `$event->wire()->modules->get('MyModule')`.
- **Prefer `Pages::saveReady` over `Pages::saved`** when the hook changes the page being saved:
  set values before the save instead of saving the page again from a `saved` hook (that triggers
  the hooks again).

## 2. Move existing hooks into files

For each `$wire->addHook…()` / `$this->addHook…()` in `site/init.php`, `site/ready.php` or a
module's `init()`/`ready()`:

1. Create one hook file. `hook` is the first argument, `type` follows from the method
   (`addHookBefore` → `before`, `addHookMethod` → `method`, …), `priority` from the options array,
   `when` is `ready` if it was in `ready.php`/`ready()`.
2. The handler: an inline closure moves as is. For `$this, 'methodName'` in a module, make the
   method public and call it: `fn(HookEvent $e) => $e->wire()->modules->get('Shop')->methodName($e)`.
   Replace `$this` inside closures with `$event->wire()`.
3. Delete the original `addHook` call, refresh modules (step 3 above) and test.
4. If the module now only had hooks to stay loaded, set `'autoload' => false` and refresh.

## 3. Change or remove a hook

The definitions are cached; each file is included only when its hook first fires.

| Change | Takes effect |
|---|---|
| Code inside `handler` | Immediately |
| `hook`, `type`, `priority`, `when`; file added, renamed or deleted | After **Modules → Refresh** (or immediately with `$config->debug` on) |

Removing a hook: delete the file and refresh. Temporarily disabling one: rename it to start with
`_` and refresh. A cached hook whose file is gone or whose definition changed clears the cache
by itself and is rediscovered on the next request (logged), but don't rely on that: refresh.

## 4. Test a hook

Run from the ProcessWire root (prefix `ddev exec`). Trigger the hooked method and check the effect:

```bash
cat <<'EOF' | php index.php --at-stdin
$ah = $modules->get('AutoloadHooks');
print_r($ah->getAll()['site/notify-on-publish'] ?? 'not registered');
echo 'attached: ', $ah->getAttachedId('site/notify-on-publish'), "\n";
$users->setCurrentUser($users->get($config->superUserPageID));
$p = $pages->new(['template' => 'article', 'parent' => '/articles/', 'title' => 'zz hook test']);
$p->publish();          // or whatever the hook reacts to
// check the effect: log entries, field values, $p->readingTime, …
$pages->delete($p, true);
EOF
```

Delete test pages and users afterwards.

## 5. Debug

| Symptom | Check |
|---|---|
| Hook not listed | File or folder starts with `_`/`.`? Module not installed? Not refreshed (debug off)? Invalid definition (`errors` log, or exception in debug)? |
| Listed but doesn't fire | Conditional selector doesn't match (`template=` checks the first argument; use `Page(template=…)::method` for the object)? Method not hookable (no `___` prefix)? `type` before/after swapped? |
| Fires but change not visible | Handler edits are live; changes to `hook`/`type`/`priority`/`when` need a refresh |
| Runs twice | Same hook also added in `init.php`/`ready.php`/a module's `init()`, or a `saved` hook that saves the page again |
| `Class not found` in a handler | Module classes: get the module first so it registers its namespace |
| `Hook '…': unknown key(s)` | Only `hook`, `handler`, `type`, `priority`, `when` are allowed |
