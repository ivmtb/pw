<?php

namespace ProcessWire;

/**
 * Ability: blueprint/find-items
 *
 * Example ability. The file name is the ability name in the module's namespace
 * (Blueprint → blueprint). It runs through the Abilities module: PHP
 * ($abilities->run('blueprint/find-items', ['limit' => 5])), REST
 * (POST /api/abilities/blueprint/find-items/run/) and, because of 'mcp' => true, as the
 * MCP tool "blueprint_find-items". Ignored when the Abilities module is not installed.
 */

use Blueprint\ItemMapper;

return [
	'label' => 'Find Blueprint items',
	'description' => 'Newest published Blueprint items the current user can view, newest first.',
	'permission' => 'page-view',
	'annotations' => ['readOnly' => true, 'idempotent' => true],
	'mcp' => true,
	'input' => [
		'type' => 'object',
		'properties' => [
			'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10, 'description' => 'Maximum number of items'],
		],
		'additionalProperties' => false,
	],
	'output' => [
		'type' => 'object',
		'required' => ['items'],
		'properties' => [
			'items' => ['type' => 'array', 'items' => [
				'type' => 'object',
				'properties' => [
					'id' => ['type' => 'integer'],
					'title' => ['type' => 'string'],
					'summary' => ['type' => 'string'],
					'created' => ['type' => 'string', 'format' => 'date-time'],
				],
			]],
		],
	],
	'execute' => function (array $input) {
		/** @var Blueprint $blueprint */
		$blueprint = wire()->modules->get('Blueprint');
		$items = [];
		foreach ($blueprint->findItems() as $item) {
			if (!$item->viewable(false)) continue;
			$items[] = ItemMapper::toArray($item);
			if (count($items) >= $input['limit']) break;
		}
		return ['items' => $items];
	},
];
