<?php

namespace ProcessWire;

/**
 * Hook: mcp/user-connectors-tab
 *
 * A "Connectors" tab in the user editor (Access → Users), for admins (user-admin): how this
 * user connects an AI app (Claude, ChatGPT) in plain words, with the addresses of the MCP
 * servers they may use (the application's, each website's), and the apps already connected
 * (Oauth module). The same guide as the apps' "Connected apps" drawer. Read-only.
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
		$config = $wire->config;
		$e = fn(string $s) => $wire->sanitizer->entities($s);
		// __() returns entity-encoded text: "**word**" in a translation becomes bold after encoding
		$bold = fn(string $html) => preg_replace('/\*\*(.+?)\*\*/', '<b>$1</b>', $html);
		$origin = ($config->https ? 'https' : 'http') . '://' . $config->httpHost . rtrim($config->urls->root, '/');
		$oauth = $modules->isInstalled('Oauth');
		$isAgent = $user->hasRole('cms-ai-agent') || $user->hasRole(Mcp::role_agent);

		// Where this user may connect AI apps
		$servers = [];
		if ($user->hasPermission(Mcp::permission_use)) {
			$servers[] = ['label' => __('The application (Office)'), 'url' => "$origin/api/mcp/"];
		}
		if ($modules->isInstalled('Cms') && $user->hasPermission('cms-mcp-use')) {
			/** @var Cms $cms */
			$cms = $modules->get('Cms');
			foreach ($cms->websitesFor($user) as $website) {
				$servers[] = ['label' => sprintf(__('Website: %s'), (string) $website->getUnformatted('title')), 'url' => "$origin/api/cms/mcp/$website->name/"];
			}
		}

		/** @var InputfieldWrapper $tab */
		$tab = $wire->wire(new InputfieldWrapper());
		$tab->attr('id', 'ProcessPageEditConnectors');
		$tab->attr('title', __('Connectors'));
		$tab->addClass('WireTab');

		$add = function (string $label, string $icon, string $html, bool $collapsed = false) use ($modules, $tab, $bold) {
			/** @var InputfieldMarkup $f */
			$f = $modules->get('InputfieldMarkup');
			$f->label = $label;
			$f->icon = $icon;
			$f->value = $bold($html);
			if ($collapsed) $f->collapsed = Inputfield::collapsedYes;
			$tab->add($f);
			return $f;
		};

		if (!$servers) {
			$add(__('Connect Claude or ChatGPT'), 'plug', '<p>' . __('This user can\'t connect AI apps yet.') . '</p><p>'
				. __('To let a **person** connect their own Claude or ChatGPT, give them **cms-ai-user** (websites) or **office-ai-user** (the application). For a separate **AI agent user**, see the guide on the Apps and AI tab.') . '</p>');
		} else {
			// 1. The address
			$fields = '';
			foreach ($servers as $server) {
				$fields .= '<p style="margin:0 0 .75em"><span style="display:block;opacity:.75;font-size:.9em">' . $e($server['label']) . '</span>'
					. '<input type="text" readonly value="' . $e($server['url']) . '" onclick="this.select()" style="width:100%;font-family:monospace" aria-label="' . $e($server['label']) . '"></p>';
			}
			$add(__('1. Copy the address'), 'link', $fields . '<p class="notes">' . __('Click the address to select it, then copy it.') . '</p>');

			// 2. The steps
			if ($oauth) {
				$who = $isAgent
					? __('A window of this site opens. Log in **as this user** (not as yourself) and click **Allow**.') . '</p><p>'
						. __('**Tip:** if the window says it will connect **as you**, you are still logged in as yourself in that browser. Log out there first (or use a private window), then log in as this user. Otherwise the AI acts as you.')
					: __('A window of this site opens. The user logs in and clicks **Allow**.');
				$steps = '<p><b>Claude</b> (claude.ai or the Claude app)</p><ol>'
					. '<li>' . __('Go to **Settings** → **Connectors**.') . '</li>'
					. '<li>' . __('Click **Add custom connector**, give it a name and paste the address. Click **Add**.') . '</li>'
					. '<li>' . __('Click **Connect** next to it.') . '</li></ol>'
					. '<p><b>ChatGPT</b> (chatgpt.com, paid plans)</p><ol>'
					. '<li>' . __('Go to **Settings** → **Apps & Connectors**.') . '</li>'
					. '<li>' . __('Under **Advanced settings**, turn on **Developer mode**, then click **Create**.') . '</li>'
					. '<li>' . __('Give it a name, paste the address, choose **OAuth** and confirm.') . '</li></ol>';
				$add(__('2. Add it to Claude or ChatGPT'), 'plus', $steps);
				$add(__('3. Allow it'), 'check', '<p>' . $who . '</p><p>' . __('Done. The app now works as this user: it can do what this user can do, and nothing more. Everything it does is in Setup → Logs → mcp.') . '</p>');
			} else {
				$add(__('2. Give the address and a key'), 'key', '<p>' . __('This site connects AI apps with an **API key** (not a sign-in window):') . '</p><ol>'
					. '<li>' . __('On the Content tab, under **API key**, choose **Generate a key** and save. Copy the key shown after saving: it is shown once.') . '</li>'
					. '<li>' . __('Give the address and the key to whoever sets up the AI app. The app then works as this user.') . '</li></ol>');
			}

			// Connected apps
			if ($oauth) {
				/** @var Oauth $oauthModule */
				$oauthModule = $modules->get('Oauth');
				$items = $oauthModule->connections(false, $user);
				$list = $items
					? '<ul>' . implode('', array_map(fn($c) => '<li><b>' . $e($c['app']) . '</b> → ' . $e($c['server'])
						. ' <span style="opacity:.7">(' . sprintf(__('connected %s'), $e(date('j M Y', strtotime($c['connected']))))
						. ($c['lastUsed'] ? ', ' . sprintf(__('last used %s'), $e(date('j M Y H:i', strtotime($c['lastUsed'])))) : '') . ')</span></li>', $items)) . '</ul>'
					: '<p>' . __('No apps connected yet.') . '</p>';
				$add(__('Connected apps'), 'plug', $list . '<p class="notes">' . __('The user disconnects them under Connected apps in the CMS or Office user menu. Removing their roles also stops the apps.') . '</p>');
			}

			// For developers
			$name = preg_replace('/[^a-z0-9]+/', '-', strtolower($user->name));
			$command = 'claude mcp add --transport http ' . $name . ' ' . $servers[0]['url'] . ($oauth ? '' : ' --header "Authorization: Bearer YOUR_API_KEY"');
			$add(__('For developers'), 'code', '<p>' . __('Claude Code:') . '</p><pre style="white-space:pre-wrap">' . $e($command) . '</pre>'
				. ($oauth ? '<p class="notes">' . __('Then run /mcp in Claude Code to sign in.') . '</p>' : '<p class="notes">' . __('Other MCP clients: send the header Authorization: Bearer YOUR_API_KEY.') . '</p>'), true);
		}

		/** @var InputfieldForm $form */
		$form = $event->return;
		// After the Apps and AI tab (Framework) or the Content tab: above the Save button
		$after = $form->find('id=ProcessPageEditAppsAi')->first();
		if (!$after || !$after->id) $after = $form->find('id=' . $process->className() . 'Content')->first();
		if ($after && $after->id) $form->insertAfter($tab, $after);
		else $form->prepend($tab);
	},
];
