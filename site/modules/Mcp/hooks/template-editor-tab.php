<?php

namespace ProcessWire;

/**
 * Hook: mcp/template-editor-tab
 *
 * Adds a read-only "MCP" tab to the template editor (Setup > Templates > Edit), before
 * "Actions". It explains what MCP exposes for the template: settings, tools, which roles can
 * use them, how fields are seen, and the migration code to change it (classes/TemplateTab.php).
 * The settings themselves are set only in the template's migration file.
 */

return [
	'hook' => 'ProcessTemplate::buildEditForm',
	'handler' => function (HookEvent $event) {
		/** @var InputfieldForm $form */
		$form = $event->return;
		/** @var Template $template */
		$template = $event->arguments(0);
		if (!$template->id || ($template->flags & Template::flagSystem)) return;

		/** @var Mcp $mcp */
		$mcp = $event->wire()->modules->get('Mcp');
		$tab = $event->wire(new \Mcp\TemplateTab($mcp))->build($template);

		$actions = null;
		foreach ($form->children() as $child) {
			if ($child->attr('id') === 'tab_actions') $actions = $child;
		}
		if ($actions) {
			$form->insertBefore($tab, $actions);
		} else {
			$form->add($tab);
		}
	},
];
