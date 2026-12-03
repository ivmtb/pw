<?php

namespace ProcessWire;

/**
 * Hook: blueprint/log-new-items
 *
 * Example hook. Writes a line to the "blueprint" log when a Blueprint item is added.
 * The AutoloadHooks module attaches it while Blueprint is installed, so Blueprint itself
 * stays 'autoload' => false. The file name is the hook id in the module's namespace.
 */

return [
	'hook' => 'Pages::added(template=' . Blueprint::template_item . ')',
	'handler' => function (HookEvent $event) {
		/** @var Page $page */
		$page = $event->arguments(0);
		$event->wire()->log->save('blueprint', "Item $page->id added: $page->title");
	},
];
