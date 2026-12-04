<?php

namespace ProcessWire;

/**
 * Framework
 *
 * Glue between Core and P3's front ends (Office, PWA, CMS): where they live, the shell data
 * the apps need, who may use Office (office-use, role office-user), the administrator role
 * (all access except the ProcessWire admin, see syncAdministrator()), and the schema every P3
 * project has (home page settings, summary, user profile fields first_name, last_name, phone).
 *
 *   Framework.module.php       module class (this file)
 *   Framework.config.php       settings: Office, App (PWA) and CMS URLs
 *   migrations/                  schema (MigrationHelper): fields, templates, role, permission
 *   api/                         ApiRouter endpoints → /api/framework/…
 *   hooks/                       hooks → framework/… (AutoloadHooks module)
 *
 * Endpoints
 * ─────────────────────────────────────────────────────────────────────
 *   GET /api/framework/office/  — Office shell: site name, logo, settings page, links
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property string $officeUrl Office URL; empty = OFFICE_URL from .env
 * @property string $appUrl App (PWA) URL; empty = APP_URL from .env
 * @property string $cmsUrl CMS app URL; empty = CMS_URL from .env
 * @property array $withholdModules Modules whose permissions, templates and fields administrators don't get
 * @property array $withholdPermissions Permissions administrators don't get
 *
 */
class Framework extends WireData implements Module, ConfigurableModule {

	/** Use the Office app at all (migrations/permissions/office-use.php, role office-user) */
	const permission_office = 'office-use';

	/** Project owner: all access except the ProcessWire admin (migrations/roles/administrator.php) */
	const role_administrator = 'administrator';

	/**
	 * Permissions administrators never get from syncAdministrator(): AI access and the CMS stay
	 * explicit roles (office-ai-user, cms-ai-user, cms-user + website roles), and
	 * page-edit-created would limit editing to their own pages
	 */
	const administratorNever = ['mcp-use', 'cms-mcp-use', 'cms-use', 'page-edit-created'];

	/** True while syncAdministrator() saves, so the save hooks don't run it again */
	protected bool $syncingAdministrator = false;

	public static function getModuleInfo(): array {
		return [
			'title' => 'P3 Framework',
			'version' => 100,
			'summary' => 'Links Core with the Office and App (PWA) front ends',
			'author' => 'Ivan Milincic',
			'icon' => 'cubes',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'RockMigrations', 'MigrationHelper', 'ApiRouter', 'AutoloadHooks'],
		];
	}

	/**
	 * Office URL (https://office.example.com), or null when not configured
	 *
	 * @return string|null
	 *
	 */
	public function officeUrl(): ?string {
		return $this->url('officeUrl', 'OFFICE_URL');
	}

	/**
	 * App (PWA) URL (https://app.example.com), or null when not configured
	 *
	 * @return string|null
	 *
	 */
	public function appUrl(): ?string {
		return $this->url('appUrl', 'APP_URL');
	}

	/**
	 * CMS app URL (https://cms.example.com), or null when not configured
	 *
	 * @return string|null
	 *
	 */
	public function cmsUrl(): ?string {
		return $this->url('cmsUrl', 'CMS_URL');
	}

	/**
	 * Give the administrator role everything that is not withheld, and take withheld things away
	 *
	 * Every permission (except administratorNever and the withheld ones), view/edit/create/add
	 * on every non-system template that defines access (except templates with
	 * 'noAdministrator' => 1 in their migration file), and view/edit on every field with
	 * access control. Templates and fields of a withheld module (its migrations/ files, per
	 * MigrationHelper) and withheld permissions are removed from the role. Saves only what
	 * changes. Runs on every migration (migrations/afterData.php) and from
	 * hooks/sync-administrator.php when a module is installed, the settings are saved, or a
	 * permission, template or field is saved, so new features need no change here.
	 *
	 * @param Permission|Template|Field|null $item Sync only this permission, template or field (null = everything)
	 *
	 */
	public function syncAdministrator(Permission|Template|Field|null $item = null): void {
		if ($this->syncingAdministrator) return;
		$role = $this->wire()->roles->get(self::role_administrator);
		if (!$role instanceof Role || !$role->id) return;

		$this->syncingAdministrator = true;
		try {
			$withheld = $this->administratorWithheld();
			$all = $item === null;
			if ($all || $item instanceof Permission) {
				$this->syncAdministratorPermissions($role, $withheld['permissions'], $all ? null : $item);
			}
			$templates = $all ? $this->wire()->templates : ($item instanceof Template ? [$item] : []);
			foreach ($templates as $template) {
				$this->syncAdministratorTemplate($role, $template, !in_array($template->name, $withheld['templates'], true));
			}
			$fields = $all ? $this->wire()->fields : ($item instanceof Field ? [$item] : []);
			foreach ($fields as $field) {
				$this->syncAdministratorField($role, $field, !in_array($field->name, $withheld['fields'], true));
			}
		} finally {
			$this->syncingAdministrator = false;
		}
	}

	/**
	 * What administrators don't get: names of permissions, templates and fields
	 *
	 * @return array{permissions: string[], templates: string[], fields: string[]}
	 *
	 */
	public function administratorWithheld(): array {
		$withheld = [
			'permissions' => array_merge(self::administratorNever, (array) $this->get('withholdPermissions')),
			'templates' => [],
			'fields' => [],
		];
		$modules = $this->wire()->modules;
		if ($modules->isInstalled('MigrationHelper')) {
			$helper = $modules->get('MigrationHelper');
			foreach ((array) $this->get('withholdModules') as $module) {
				if ($module === $this->className()) continue;
				foreach ($helper->getDefinitions($module) as $definition) {
					if (array_key_exists($definition['type'], $withheld)) $withheld[$definition['type']][] = $definition['name'];
				}
			}
		}
		// page-view is required for any access at all
		$withheld['permissions'] = array_values(array_diff(array_unique($withheld['permissions']), ['page-view']));
		return $withheld;
	}

	/**
	 * @param Role $role
	 * @param string[] $withheld
	 * @param Permission|null $only
	 *
	 */
	protected function syncAdministratorPermissions(Role $role, array $withheld, ?Permission $only): void {
		$permissions = $only ? [$only] : $this->wire()->permissions->find('include=all');
		$changed = false;
		foreach ($permissions as $permission) {
			/** @var Permission $permission */
			$grant = !in_array($permission->name, $withheld, true);
			$has = $role->permissions->has($permission);
			if ($grant === $has) continue;
			$grant ? $role->addPermission($permission) : $role->removePermission($permission);
			$changed = true;
		}
		if ($changed) $role->save();
	}

	/**
	 * @param Role $role
	 * @param Template $template
	 * @param bool $grant
	 *
	 */
	protected function syncAdministratorTemplate(Role $role, Template $template, bool $grant): void {
		// System templates (admin, user, role…) and templates that inherit access are left alone
		if (($template->flags & Template::flagSystem) || !$template->useRoles) return;
		// 'noAdministrator' => 1 in a template's migration file: superusers only (e.g. activity_entry)
		if ($template->get('noAdministrator')) $grant = false;
		$changed = false;
		foreach (['view', 'edit', 'create', 'add'] as $type) {
			if ($template->hasRole($role, $type) === $grant) continue;
			$grant ? $template->addRole($role, $type) : $template->removeRole($role, $type);
			$changed = true;
		}
		if ($changed) $template->save();
	}

	/**
	 * @param Role $role
	 * @param Field $field
	 * @param bool $grant
	 *
	 */
	protected function syncAdministratorField(Role $role, Field $field, bool $grant): void {
		if (!$field->useRoles) return;
		$changed = false;
		foreach (['view' => 'viewRoles', 'edit' => 'editRoles'] as $type => $property) {
			$ids = array_map('intval', (array) $field->get($property));
			// Guest in viewRoles means everyone may view: ProcessWire stores only guest then
			if ($type === 'view' && $grant && in_array((int) $this->wire()->config->guestUserRolePageID, $ids, true)) continue;
			if (in_array($role->id, $ids, true) === $grant) continue;
			$ids = $grant ? [...$ids, $role->id] : array_values(array_diff($ids, [$role->id]));
			$field->setRoles($type, $ids);
			$changed = true;
		}
		if ($changed) $field->save();
	}

	/**
	 * A module setting, or the .env variable when the setting is empty
	 *
	 * @param string $setting
	 * @param string $env
	 * @return string|null
	 *
	 */
	protected function url(string $setting, string $env): ?string {
		$url = trim((string) $this->get($setting));
		if ($url === '' && function_exists(__NAMESPACE__ . '\env')) $url = trim((string) env($env, ''));
		return $url === '' ? null : rtrim($url, '/') . '/';
	}
}
