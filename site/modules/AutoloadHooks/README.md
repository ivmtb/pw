# Autoload Hooks

Loads ProcessWire hooks from files, so each hook lives in its own small file instead of in
`site/ready.php` or inside a module class.

## Adding a hook

Create a PHP file in `site/hooks/`, or in the `hooks/` folder of a site module. The file returns
the hook name and the function to run:

```php
<?php

namespace ProcessWire;

/**
 * Hook: site/notify-on-publish
 */

return [
	'hook' => 'Pages::published(template=article)',
	'handler' => function (HookEvent $event) {
		$page = $event->arguments(0);
		// ...
	},
];
```

Hooks in a module's folder are active only while that module is installed. Files starting with
`_` are skipped. `site/modules/Blueprint/hooks/log-new-items.php` is a working example.

## All settings

`site/hooks/article-reading-time.php` adds `$page->readingTime` to article pages:

```php
<?php

namespace ProcessWire;

/**
 * Hook: site/article-reading-time
 *
 * Adds $page->readingTime (minutes) to article pages.
 */

return [
	// Required. What to hook: 'Class::method', a conditional hook such as
	// 'Pages::saved(template=article)', a CSV string or an array of strings.
	'hook' => 'Page(template=article)::readingTime',

	// Required. The function to run. Receives a HookEvent.
	'handler' => function (HookEvent $event) {
		$page = $event->object;
		$words = str_word_count(strip_tags((string) $page->body));
		$event->return = max(1, (int) ceil($words / 200));
	},

	// Optional. before, after (default), method (adds a method) or property (adds a property).
	'type' => 'property',

	// Optional. Hooks with lower numbers run first. Default 100.
	'priority' => 100,

	// Optional. When to attach the hook: init (default) or ready.
	'when' => 'init',
];
```

| Setting | Required | Values | Default |
|---|---|---|---|
| `hook` | yes | `'Pages::saved'`, `'Pages::saved(template=article)'`, `'Pages::saved, Pages::deleted'`, `['Pages::saved', 'Pages::deleted']` | |
| `handler` | yes | `function (HookEvent $event) {…}` or any callable | |
| `type` | no | `before`, `after`, `method`, `property` | `after` |
| `priority` | no | number, lower runs first | `100` |
| `when` | no | `init`, `ready` | `init` |

Any other key is an error, so typos are reported instead of being silently ignored.

## When new hooks take effect

The list of hook files is cached. A new, renamed or deleted hook file, or a change to `hook`,
`type`, `priority` or `when`, takes effect after **Modules → Refresh** (or after installing or
uninstalling a module). Changes inside `handler` take effect immediately. With `$config->debug`
on, files are checked on every request, so everything takes effect immediately.

A hook file is only loaded when its hook runs, so a site can have many hooks without slowing
down requests that don't use them.

## Settings

**Modules → Configure → AutoloadHooks** lists every hook and the file it comes from. Opening the
page also refreshes the list.

Developer details are in `AGENTS.md`.

## Requirements

ProcessWire 3.0.200+ and PHP 8.2+.
