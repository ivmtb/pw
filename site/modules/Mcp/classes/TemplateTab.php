<?php

namespace Mcp;

use ProcessWire\InputfieldMarkup;
use ProcessWire\InputfieldWrapper;
use ProcessWire\MarkupAdminDataTable;
use ProcessWire\Mcp;
use ProcessWire\Template;
use ProcessWire\Wire;

/**
 * Read-only "MCP" tab in the template editor (Setup > Templates > Edit)
 *
 * Shows what the MCP server exposes for the template: its settings, the tools they create,
 * how each field is seen, which roles can use each tool, and the migration code to change it.
 * Nothing here can be edited: "mcp", "mcpFields" and "mcpDescription" are set only in the
 * template's RockMigrations file, so the setting is in git and deploys with the schema.
 * Added by hooks/template-editor-tab.php.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class TemplateTab extends Wire {

	/** What each operation lets a client do */
	const operationInfo = [
		'find' => 'Search and list pages: text in title/name, selector filter, parent, status, sort, paging.',
		'get' => 'Read all exposed values of one page by ID.',
		'create' => 'Add a page. Saved unpublished unless the client sets "published": true.',
		'update' => 'Change the given fields of one page. Other values stay as they are.',
		'trash' => 'Move a page to the trash (never deletes it).',
	];

	/** What each field access value means */
	const accessInfo = [
		'write' => 'read and write',
		'read' => 'read only',
		'excluded' => 'not exposed (not in mcpFields)',
	];

	protected Mcp $mcp;

	public function __construct(Mcp $mcp) {
		parent::__construct();
		$this->mcp = $mcp;
	}

	/**
	 * The tab, ready to add to the ProcessTemplate edit form
	 */
	public function build(Template $template): InputfieldWrapper {
		$info = $this->mcp->content()->describe($template);

		/** @var InputfieldWrapper $tab */
		$tab = $this->wire(new InputfieldWrapper());
		$tab->attr('id', 'tab_mcp');
		$tab->attr('title', 'MCP');
		$tab->attr('class', 'WireTab');

		$tab->add($this->markup('mcp_about', 'About', $this->renderAbout($info)));
		$tab->add($this->markup('mcp_settings', 'Settings', $this->renderSettings($info)));
		if ($info['enabled']) {
			$tab->add($this->markup('mcp_tools', 'Tools', $this->renderTools($info),
				'One tool per operation. Clients only see the tools their user may run.'));
			$tab->add($this->markup('mcp_roles', 'Who can use the tools', $this->renderRoles($info),
				'Checked per role with the same rules as the tools: the role needs mcp_use to connect, and the operation\'s permission with access to this template (Access tab). Users combine all their roles.'));
		}
		$tab->add($this->markup('mcp_fields', 'Fields', $this->renderFields($info),
			'How MCP clients see each field of this template. Field access (Access tab of a field) still applies per user.',
			!$info['enabled']));
		$tab->add($this->markup('mcp_code', 'Change these settings', $this->renderCode($template, $info),
			'', false));

		return $tab;
	}

	// ─────────────────────────────────────────────────────────────────
	// Sections
	// ─────────────────────────────────────────────────────────────────

	protected function renderAbout(array $info): string {
		$out = '<p>The MCP server (<code>/api/mcp/</code>) lets site users work with content from Claude, ChatGPT '
			. 'or other AI clients, with their personal API key and their own permissions. A template is only '
			. 'available there when its migration file opts in.</p>';

		$out .= $info['enabled']
			? '<p><strong>This template is exposed to MCP</strong> with: ' . $this->codeList($info['operations']) . '.</p>'
			: '<p><strong>This template is not exposed to MCP.</strong> MCP clients can\'t see or change its pages.</p>';

		$out .= '<p class="description">This tab is read-only. The settings live in the template\'s migration file, '
			. 'so they are reviewed in git and deployed with the schema. A value set any other way would be '
			. 'overwritten by the next migration or never reach other environments.</p>';

		$warnings = [];
		if ($info['unknownOperations']) {
			$warnings[] = 'Unknown operations in "mcp" are ignored: ' . $this->codeList($info['unknownOperations'])
				. '. Valid: ' . $this->codeList(ContentAbilities::operations) . '.';
		}
		if ($info['unknownFields']) {
			$warnings[] = 'Fields in "mcpFields" that this template doesn\'t have: ' . $this->codeList($info['unknownFields']) . '.';
		}
		if ($info['enabled'] && $info['file'] === null) {
			$warnings[] = 'No migration file for this template was found, so this setting was probably made outside '
				. 'migrations. It won\'t reach other environments. Move it into a migration file.';
		}
		if ($info['enabled'] && $info['description'] === '') {
			$warnings[] = 'No "mcpDescription". A short description helps the AI model pick the right tools.';
		}
		foreach ($warnings as $warning) {
			$out .= '<p class="ui-state-error-text"><i class="fa fa-warning"></i> ' . $warning . '</p>';
		}
		return $out;
	}

	protected function renderSettings(array $info): string {
		$table = $this->table(['Setting', 'Value', 'What it does']);
		$table->row([
			'<code>mcp</code>',
			$info['operations'] ? $this->codeList($info['operations']) : '<em>not set</em>',
			'Operations clients get, any of ' . $this->codeList(ContentAbilities::operations)
			. '. Each becomes one tool. Leave it out to keep the template away from MCP.',
		]);
		$table->row([
			'<code>mcpFields</code>',
			$info['mcpFields'] ? $this->codeList($info['mcpFields']) : '<em>not set: all fields</em>',
			'Optional. Only these fields are read and written. Use it to keep internal fields away from clients.',
		]);
		$table->row([
			'<code>mcpDescription</code>',
			$info['description'] !== '' ? $this->encode($info['description']) : '<em>not set</em>',
			'Optional. What these pages are, in a sentence. Shown to the model in the server instructions and tool descriptions.',
		]);
		return $table->render();
	}

	protected function renderTools(array $info): string {
		$table = $this->table(['Operation', 'MCP tool', 'Ability', 'Permission', 'What it does']);
		foreach ($info['tools'] as $op => $tool) {
			$table->row([
				'<code>' . $op . '</code>',
				'<code>' . $this->encode($tool['tool']) . '</code>',
				'<code>' . $this->encode($tool['ability']) . '</code>',
				$this->encode($tool['permission']),
				self::operationInfo[$op],
			]);
		}
		return $table->render()
			. '<p class="description">Abilities also run over REST (<code>/api/abilities/…</code>). Every read and write goes '
			. 'through JsonApi, so page access, field access and validation are the same as on <code>/api/pw/</code>.</p>';
	}

	protected function renderRoles(array $info): string {
		$table = $this->table(array_merge(['Role', 'mcp_use (connect)'], array_keys($info['tools'])));
		foreach ($info['roles'] as $role) {
			$row = ['<code>' . $this->encode($role['name']) . '</code>' . ($role['superuser'] ? ' <em>(all)</em>' : ''), $this->check($role['mcpUse'])];
			foreach ($role['operations'] as $allowed) $row[] = $this->check($allowed);
			$table->row($row);
		}
		return $table->render();
	}

	protected function renderFields(array $info): string {
		if (!$info['fields']) return '<p><em>This template has no fields with values.</em></p>';
		$table = $this->table(['Field', 'Label', 'Kind', 'In MCP']);
		foreach ($info['fields'] as $field) {
			$access = self::accessInfo[$field['access']];
			if ($field['restricted'] && $field['access'] !== 'excluded') $access .= ', limited by field access';
			if (!$info['enabled']) $access = '<span class="detail">' . $access . ' (if exposed)</span>';
			$table->row([
				'<code>' . $this->encode($field['name']) . '</code>',
				$this->encode($field['label']),
				$this->encode($field['kind']),
				$access,
			]);
		}
		return $table->render()
			. '<p class="description">Read-only fields are returned but can\'t be set: comments, PageTable, layout and '
			. 'other kinds content tools don\'t support yet. Fields only some roles may view or edit are left out of '
			. 'the tools for other users.</p>';
	}

	protected function renderCode(Template $template, array $info): string {
		if ($info['file'] !== null) {
			$out = '<p>Edit <code>' . $this->encode($info['file']) . '</code> and run migrations (Modules &gt; Refresh, '
				. 'or deploy). The tools change right away: clients see the new list the next time they list tools.</p>';
		} else {
			$out = '<p>Add these keys to the template\'s migration file (<code>site/RockMigrations/templates/'
				. $this->encode($template->name) . '.php</code>, or the module\'s <code>RockMigrations/templates/</code> '
				. 'folder for a module template), then run migrations.</p>';
		}

		if ($info['enabled']) {
			$lines = ["\t'mcp' => " . $this->phpList($info['operations']) . ','];
			if ($info['mcpFields']) $lines[] = "\t'mcpFields' => " . $this->phpList($info['mcpFields']) . ',';
			if ($info['description'] !== '') $lines[] = "\t'mcpDescription' => " . var_export($info['description'], true) . ',';
			$intro = '// current settings';
		} else {
			$fields = array_map(fn($f) => $f['name'], array_filter($info['fields'], fn($f) => $f['access'] !== 'read'));
			$lines = [
				"\t'mcp' => " . $this->phpList(ContentAbilities::operations) . ', // any subset',
				"\t'mcpFields' => " . $this->phpList($fields) . ', // optional: only these fields',
				"\t'mcpDescription' => 'What these pages are, in one sentence', // optional",
			];
			$intro = '// to expose this template';
		}
		$code = "return [\n\t// …\n\t$intro\n" . implode("\n", $lines) . "\n];";
		$out .= '<pre style="white-space:pre-wrap;padding:1em;border:1px solid rgba(0,0,0,.1)"><code>' . $this->encode($code) . '</code></pre>';

		$out .= '<p class="description">To remove the template from MCP, set <code>\'mcp\' =&gt; []</code>. Deleting the key '
			. 'changes nothing: migrations only set the keys a file contains, so the saved value would stay. '
			. 'Users also need the <code>mcp_use</code> permission and an API key (user editor) to connect.</p>';
		return $out;
	}

	// ─────────────────────────────────────────────────────────────────
	// Helpers
	// ─────────────────────────────────────────────────────────────────

	protected function markup(string $name, string $label, string $value, string $notes = '', bool $collapsed = false): InputfieldMarkup {
		/** @var InputfieldMarkup $f */
		$f = $this->wire()->modules->get('InputfieldMarkup');
		$f->attr('name', $name);
		$f->label = $label;
		$f->value = $value;
		if ($notes !== '') $f->notes = $notes;
		if ($collapsed) $f->collapsed = \ProcessWire\Inputfield::collapsedYes;
		return $f;
	}

	protected function table(array $header): MarkupAdminDataTable {
		/** @var MarkupAdminDataTable $table */
		$table = $this->wire()->modules->get('MarkupAdminDataTable');
		$table->setEncodeEntities(false);
		$table->setSortable(false);
		$table->headerRow($header);
		return $table;
	}

	protected function check(bool $yes): string {
		return $yes ? '<i class="fa fa-check" title="yes"></i>' : '<span class="detail">—</span>';
	}

	protected function codeList(array $items): string {
		return implode(', ', array_map(fn($item) => '<code>' . $this->encode((string) $item) . '</code>', $items));
	}

	protected function phpList(array $items): string {
		return '[' . implode(', ', array_map(fn($item) => var_export((string) $item, true), $items)) . ']';
	}

	protected function encode(string $text): string {
		return $this->wire()->sanitizer->entities($text);
	}
}
