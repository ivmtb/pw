<?php

namespace ProcessWire;

/**
 * Hook: framework/user-apps-tab
 *
 * An "Apps & AI" tab in the user editor (Access → Users), for admins (user-admin): which P3
 * apps this user can open (Office, CMS and its websites), whether it is an AI agent or may
 * connect its own AI apps, warnings for common mistakes, and short guides for the kinds of
 * user (Office user, administrator, CMS user, AI agent). Read-only: roles are still set in the Roles field.
 * The CMS and AI parts appear when the Cms / Mcp modules are installed.
 */

return [
	'hook' => 'ProcessPageEdit::buildForm',
	'handler' => function (HookEvent $event) {
		/** @var ProcessPageEdit $process */
		$process = $event->object;
		$user = $process->getPage();
		$wire = $event->wire();
		if (!$user instanceof User || !$user->id || !$wire->user->hasPermission('user-admin')) return;

		$modules = $wire->modules;
		$hasCms = $modules->isInstalled('Cms');
		$hasMcp = $modules->isInstalled('Mcp');
		$e = fn(string $s) => $wire->sanitizer->entities($s);
		// __() returns entity-encoded text: "**word**" in a translation becomes bold after encoding
		$bold = fn(string $html) => preg_replace('/\*\*(.+?)\*\*/', '<b>$1</b>', $html);
		$has = fn(string $role) => $user->hasRole($role);
		$superuser = $user->isSuperuser();

		// ─── Status ───────────────────────────────────────────────────
		$rows = [];
		$warnings = [];
		$yes = fn(string $text) => "<li>✅ $text</li>";
		$no = fn(string $text) => "<li>⬜ $text</li>";

		if ($has(Framework::role_administrator) && !$superuser) {
			$rows[] = $yes(__('**Administrator**: every feature in Office and the API (not the ProcessWire admin)'));
		}

		$rows[] = $user->hasPermission('office-use')
			? $yes(__('Can open **Office**'))
			: $no(__('Can\'t open Office (role **office-user**)'));

		if ($hasCms) {
			/** @var Cms $cms */
			$cms = $modules->get('Cms');
			$sites = $cms->websitesFor($user)->explode('title');
			$names = $sites ? ': ' . $e(implode(', ', $sites)) : '';
			$rows[] = $user->hasPermission('cms-use')
				? ($superuser || $sites ? $yes(__('Can open the **CMS**') . $names) : $yes(__('Can open the **CMS**, but has no website to edit')))
				: $no(__('Can\'t open the CMS (role **cms-user**)') . $names);
			$websiteRole = $has('website-admin') || $has('website-editor');
			if ($has('cms-user') && !$websiteRole && !$superuser) $warnings[] = __('Has **cms-user** but no website role: add **website-editor** or **website-admin**, or the CMS is empty for them.');
			if ($websiteRole && !$superuser && !$user->getUnformatted('websites')?->count()) $warnings[] = __('Has a website role but no website ticked in **Websites**.');
			if ($has('cms-ai-agent') && !$websiteRole && !$superuser) $warnings[] = __('Is a website AI agent (**cms-ai-agent**) without **website-editor** or **website-admin**: it can connect but change nothing.');
		}

		if ($hasMcp) {
			$agent = [];
			if ($has('cms-ai-agent')) $agent[] = __('websites');
			if ($has('office-ai-agent')) $agent[] = __('the application');
			if ($agent) $rows[] = '<li>🤖 ' . sprintf(__('**AI agent** for %s'), $e(implode(' and ', $agent))) . '</li>';
			$own = [];
			if ($has('cms-ai-user')) $own[] = __('websites');
			if ($has('office-ai-user')) $own[] = __('the application');
			if ($own) $rows[] = $yes(sprintf(__('May connect their own AI apps (Claude, ChatGPT) to %s'), $e(implode(' and ', $own))));
			if ($agent && ($has('cms-user') || $has('office-user'))) $warnings[] = __('AI agent users shouldn\'t open the apps: remove **cms-user** / **office-user**.');
			if ($agent && $has(Framework::role_administrator)) $warnings[] = __('AI agent users shouldn\'t be **administrator**: give them only the roles for their work.');
			if ($agent && $own) $warnings[] = __('Is both an AI agent and a person connecting their own AI apps: an agent user gets only ***-ai-agent**, a person only ***-ai-user**.');
		}

		/** @var InputfieldWrapper $tab */
		$tab = $wire->wire(new InputfieldWrapper());
		$tab->attr('id', 'ProcessPageEditAppsAi');
		$tab->attr('title', __('Apps and AI'));
		$tab->addClass('WireTab');

		/** @var InputfieldMarkup $status */
		$status = $modules->get('InputfieldMarkup');
		$status->label = __('This user');
		$status->icon = 'user';
		$status->value = $bold('<ul style="list-style:none;padding:0;margin:0;line-height:2">' . implode('', $rows) . '</ul>'
			. ($warnings ? '<div class="uk-alert uk-alert-warning" style="margin-top:1em"><b>' . __('Check') . '</b><ul>' . implode('', array_map(fn($w) => "<li>$w</li>", $warnings)) . '</ul></div>' : ''));
		$status->notes = __('Change access with the Roles field (and Websites) on the Content tab, then save.');
		$tab->add($status);

		// ─── Guides ───────────────────────────────────────────────────
		$guide = function (string $label, string $icon, string $html) use ($modules, $tab, $bold) {
			/** @var InputfieldMarkup $f */
			$f = $modules->get('InputfieldMarkup');
			$f->label = $label;
			$f->icon = $icon;
			$f->collapsed = Inputfield::collapsedYes;
			$f->value = $bold($html);
			$tab->add($f);
		};
		$ol = fn(array $steps) => '<ol>' . implode('', array_map(fn($s) => "<li>$s</li>", $steps)) . '</ol>';

		$guide(__('Office user'), 'briefcase', $ol([
			__('Roles: **office-user** (opens Office) + the roles for their work (sales, accounting…).'),
			__('To cut someone off Office, remove **office-user**; nothing else changes.'),
		]));

		$guide(__('Administrator (project owner)'), 'star', $ol([
			__('Roles: **administrator**. They can open Office and do everything there and in the API: every feature, including ones added later.'),
			__('They can\'t open the ProcessWire admin: that is for developers (superusers).'),
			__('Not included: AI access and the CMS. Add **office-ai-user**, or **cms-user** + **website-admin** and their websites, when they need them.'),
			__('Features can be withheld from all administrators in Modules → Configure → P3 Framework.'),
		]));

		if ($hasCms) {
			$guide(__('CMS user'), 'globe', $ol([
				__('Roles: **cms-user** (opens the CMS) + **website-editor** (pages, items, menus) or **website-admin** (also the website\'s settings).'),
				__('Websites: tick the websites they edit.'),
				__('To cut someone off the CMS, remove **cms-user**.'),
			]));
		}

		if ($hasMcp) {
			$ul = fn(array $items) => '<ul>' . implode('', array_map(fn($s) => "<li>$s</li>", $items)) . '</ul>';
			$h = fn(string $text) => '<p style="margin:1.25em 0 .25em"><b>' . $text . '</b></p>';
			$roleOwn = $hasCms ? __('**cms-ai-user** (websites) or **office-ai-user** (the application)') : __('**office-ai-user**');

			$html = $h(__('1. As you, or as itself?'))
				. $ul([
					sprintf(__('**With your own account: the AI acts as you.** No new user. Your name shows in "Modified by" and it can do exactly what you can. Give your account %s. Best when you work with Claude or ChatGPT yourself.'), $roleOwn),
					__('**With its own account: the AI acts as itself.** A separate user for the AI (an "AI agent user"). Its own name shows in "Modified by", it can do only what you give it, and you can switch it off without touching anyone else. Best for an AI that works on its own or for a client.'),
				]);

			$html .= $h(__('2. Create an AI agent user (its own account)'));
			if ($hasCms) {
				$html .= '<p style="margin:.25em 0">' . __('**For one website:**') . '</p>' . $ul([
					__('Add a new user named after the agent, e.g. **acme-agent**.'),
					__('Give it a long random password. You only need it to approve OAuth; nobody logs in with it otherwise.'),
					__('Roles: **website-editor** (or **website-admin** to also change the website\'s settings) + **cms-ai-agent**.'),
					__('Websites: tick **only** the website it manages.'),
					__('Never give it **cms-user**: agents don\'t open the CMS.'),
				]);
			}
			$html .= '<p style="margin:.25em 0">' . __('**For the application (Office):**') . '</p>' . $ul([
				__('Roles: the roles for its work + **office-ai-agent**.'),
				__('Never give it **office-user**: agents don\'t open Office.'),
			]);

			$html .= $h(__('3. Connect it'))
				. '<p style="margin:.25em 0">' . __('Open the agent user and go to its **Connectors** tab: it has the address and the steps.') . '</p>' . $ul([
					__('**With OAuth** (Claude, ChatGPT): follow the steps there. When the window of this site opens, log in **as the agent user**, not as yourself, and click **Allow**.'),
					__('**With an API key** (Claude Code, Cursor, scripts): on the agent user\'s Content tab → **API key** → **Generate a key** → save, copy the key (shown only once) and give it with the address to whoever sets up the AI app.'),
				])
				. '<p>' . __('Everything an AI does is in Setup → Logs → **mcp**.') . '</p>';

			$guide(__('AI agents'), 'android', $html);
		}

		/** @var InputfieldForm $form */
		$form = $event->return;
		// Right after the Content tab: above the Save button, which ProcessWire adds at the end
		// (its id is the editor's class + "Content": ProcessUserContent in the user editor)
		$content = $form->find('id=' . $process->className() . 'Content')->first();
		if ($content && $content->id) $form->insertAfter($tab, $content);
		else $form->prepend($tab);
	},
];
