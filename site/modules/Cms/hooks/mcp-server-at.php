<?php

namespace ProcessWire;

/**
 * Hook: cms/mcp-server-at
 *
 * After Mcp::serverAt($path): /api/cms/mcp/{site}/ is a website's MCP server, for the OAuth
 * module (protected resource metadata, consent screen in the CMS app). Only existing,
 * published websites; access is checked again when the server is used.
 */

return [
	'hook' => 'Mcp::serverAt',
	'handler' => function (HookEvent $event) {
		if ($event->return) return;
		$path = '/' . trim(explode('?', (string) $event->arguments(0), 2)[0], '/') . '/';
		$root = rtrim($event->wire()->config->urls->root, '/');
		if (!preg_match('#^' . preg_quote($root, '#') . '/api/cms/mcp/([a-z0-9_.-]+)/$#', $path, $m)) return;
		/** @var Cms $cms */
		$cms = $event->wire()->modules->get('Cms');
		$website = $cms->website($m[1]);
		if (!$website || $website->isUnpublished()) return;
		$event->return = [
			'id' => "cms:$website->name",
			'title' => (string) $website->getUnformatted('title') ?: $website->name,
			'permission' => Cms::permission_mcp,
			'app' => 'cms',
		];
	},
];
