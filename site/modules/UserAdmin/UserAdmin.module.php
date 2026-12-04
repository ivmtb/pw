<?php

namespace ProcessWire;

/**
 * UserAdmin
 *
 * User management for the apps: list, create, edit, deactivate and delete users, and give
 * them roles, through the API instead of the ProcessWire admin (which only superusers use).
 * Office's Users screen is built on it. Access follows ProcessWire's own rules for the
 * user-admin permission (PagePermissions, ProcessUser): administrators have it through the
 * Framework module; user-admin-all and user-admin-[role] narrow it when installed.
 *
 *   UserAdmin.module.php         module class (this file)
 *   api/                         ApiRouter endpoints → /api/user-admin/…
 *
 * Endpoints
 * ─────────────────────────────────────────────────────────────────────
 *   GET    /api/user-admin/users/        — users the current user may see (search, role, status, sort, paging)
 *   POST   /api/user-admin/users/        — create a user
 *   GET    /api/user-admin/users/{id}/   — one user, with the roles that may be given to them
 *   PATCH  /api/user-admin/users/{id}/   — change a user (only the keys sent)
 *   DELETE /api/user-admin/users/{id}/   — delete a user
 *   GET    /api/user-admin/roles/        — roles that may be given to a new user
 *   GET    /api/user-admin/users/{id}/connections/        — their OAuth apps and API key
 *   DELETE /api/user-admin/users/{id}/connections/{app}/  — disconnect an app
 *   POST   /api/user-admin/users/{id}/api-key/            — new personal API key (shown once)
 *   DELETE /api/user-admin/users/{id}/api-key/            — revoke their API key
 *
 * Rules
 * ─────────────────────────────────────────────────────────────────────
 *   - Superusers are never listed or changed by anyone else, and the superuser role is never
 *     given or taken here: developers manage superusers in the ProcessWire admin.
 *   - Roles the current user may not give are kept as they are when a user is saved.
 *   - Nobody changes their own roles, status or password here, or deletes themselves.
 *   - Inactive = unpublished: ProcessWire refuses the login, ends open sessions, and Auth
 *     and Oauth refuse the user's API keys and tokens.
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 */
class UserAdmin extends WireData implements Module {

	/** ProcessWire's permission to manage users (system permission) */
	const permission = 'user-admin';

	/** Profile fields shown and edited with the user (Framework module), when the user template has them */
	const profileFields = ['first_name', 'last_name', 'phone'];

	/** Sort keys accepted by find() */
	const sortKeys = ['name', 'email', 'first_name', 'last_name', 'created', 'modified'];

	/** Passwords: at least this many characters, with a letter and a digit */
	const passwordMinLength = 8;

	public static function getModuleInfo(): array {
		return [
			'title' => 'User Admin',
			'version' => 100,
			'summary' => 'User management for the apps (Office): users, roles, status, through the API',
			'author' => 'Ivan Milincic',
			'icon' => 'users',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'ApiRouter', 'Validation', 'Framework'],
		];
	}

	/**
	 * Whether the current user may manage users at all (permission user-admin)
	 *
	 * @return bool
	 *
	 */
	public function canManage(): bool {
		$user = $this->wire()->user;
		return $user->isLoggedin() && $user->hasPermission(self::permission);
	}

	/**
	 * Whether the current user may see this user in the list (everyone except guest and, for
	 * non-superusers, superusers)
	 *
	 * @param User $target
	 * @return bool
	 *
	 */
	public function viewable(User $target): bool {
		if (!$target->id || $target->isGuest() || !$this->canManage()) return false;
		return !$target->isSuperuser() || $this->wire()->user->isSuperuser();
	}

	/**
	 * Whether the current user may change this user (ProcessWire's user-admin rules, as in
	 * PagePermissions::userEditable(), without the admin's Process checks)
	 *
	 * @param User $target
	 * @return bool
	 *
	 */
	public function editable(User $target): bool {
		if (!$this->viewable($target)) return false;
		$user = $this->wire()->user;
		if ($user->isSuperuser()) return true;

		// user-admin-all / user-admin-[role] installed: they decide which users may be edited
		$userAdminPerms = $this->wire()->permissions->getPermissionNameIds('user-admin-');
		if (empty($userAdminPerms)) return true;
		if (isset($userAdminPerms['user-admin-all'])) {
			if ($user->hasPermission('user-admin-all')) return true;
		}
		$nonGuest = 0;
		foreach ($target->roles as $role) {
			if ($role->name === 'guest') continue;
			$nonGuest++;
			$name = "user-admin-$role->name";
			if (isset($userAdminPerms[$name]) && $user->hasPermission($name)) return true;
		}
		// Users with only the guest role need no role-specific permission
		return $nonGuest === 0;
	}

	/**
	 * Whether the current user may delete this user (not themselves)
	 *
	 * @param User $target
	 * @return bool
	 *
	 */
	public function deleteable(User $target): bool {
		return $target->id !== $this->wire()->user->id && $this->editable($target);
	}

	/**
	 * Roles the current user may give to or take from a user (ProcessUser::getEditableRoles()
	 * rules), never guest or superuser
	 *
	 * A role with user-admin may only be given by someone with user-admin-all (when that
	 * permission is installed), or to a user who already manages users.
	 *
	 * @param User|null $target The user being edited; null for a new user
	 * @return Role[] Keyed by role name, sorted by name
	 *
	 */
	public function assignableRoles(?User $target = null): array {
		$user = $this->wire()->user;
		$superuser = $user->isSuperuser();
		$superuserRoleId = (int) $this->wire()->config->superUserRolePageID;
		$userAdminAll = $this->wire()->permissions->get('user-admin-all');
		$hasUserAdminAll = $userAdminAll->id && $user->hasPermission($userAdminAll);

		$targetIsUserAdmin = false;
		if ($target && $target->id) {
			foreach ($target->roles as $role) {
				if ($role->hasPermission(self::permission)) $targetIsUserAdmin = true;
			}
		}

		$roles = [];
		foreach ($this->wire()->roles as $role) {
			/** @var Role $role */
			if ($role->name === 'guest' || $role->id === $superuserRoleId) continue;
			if (!$superuser) {
				if ($role->hasPermission(self::permission) && !$targetIsUserAdmin && !$hasUserAdminAll) continue;
				if ($userAdminAll->id && !$hasUserAdminAll && !$user->hasPermission("user-admin-$role->name")) continue;
			}
			$roles[$role->name] = $role;
		}
		ksort($roles);
		return $roles;
	}

	/**
	 * Find users for the list
	 *
	 * @param array $options `q` (name, email, first or last name), `role` (role name), `status`
	 *   (active, inactive, all), `sort` (one of sortKeys, "-" for descending), `start`, `limit`
	 * @return array{items: array[], total: int, start: int, limit: int}
	 *
	 */
	public function find(array $options): array {
		$sanitizer = $this->wire()->sanitizer;
		$config = $this->wire()->config;
		$start = max(0, (int) ($options['start'] ?? 0));
		$limit = min(100, max(1, (int) ($options['limit'] ?? 20)));
		$sort = (string) ($options['sort'] ?? 'name');

		$selector = [
			'include=all',
			'id!=' . (int) $config->guestUserPageID,
			"start=$start",
			"limit=$limit",
		];
		if (!$this->wire()->user->isSuperuser()) $selector[] = 'roles!=' . (int) $config->superUserRolePageID;

		$q = trim((string) ($options['q'] ?? ''));
		if ($q !== '') {
			$searchFields = array_merge(['name', 'email'], $this->profileFieldNames(['first_name', 'last_name']));
			$selector[] = implode('|', $searchFields) . '%=' . $sanitizer->selectorValue($q);
		}

		$role = (string) ($options['role'] ?? '');
		if ($role !== '') {
			$roleId = $this->wire()->roles->get($sanitizer->pageName($role))->id;
			$selector[] = 'roles=' . (int) $roleId; // unknown role → 0: no users
		}

		$status = (string) ($options['status'] ?? 'all');
		if ($status === 'active') $selector[] = 'status<' . Page::statusUnpublished;
		if ($status === 'inactive') $selector[] = 'status>=' . Page::statusUnpublished;

		$key = ltrim($sort, '-');
		if (!in_array($key, self::sortKeys, true) || (!in_array($key, ['name', 'email', 'created', 'modified'], true) && !$this->profileFieldNames([$key]))) {
			$sort = $key = 'name';
		}
		$selector[] = "sort=$sort";
		if ($key !== 'name') $selector[] = 'sort=name';

		$users = $this->wire()->users->find(implode(', ', $selector));
		return [
			'items' => array_map(fn(User $user) => $this->toArray($user), $users->getArray()),
			'total' => $users->getTotal(),
			'start' => $start,
			'limit' => $limit,
		];
	}

	/**
	 * A user as the API returns it
	 *
	 * @param User $user
	 * @param bool $withRoles Add `assignableRoles`: roles the current user may give or take
	 * @return array
	 *
	 */
	public function toArray(User $user, bool $withRoles = false): array {
		$fields = [];
		foreach ($this->profileFieldNames() as $name) $fields[$name] = (string) $user->getUnformatted($name);
		$isSelf = $user->id === $this->wire()->user->id;
		$editable = $this->editable($user);
		$data = [
			'id' => $user->id,
			'name' => $user->name,
			'email' => (string) $user->email,
			'fields' => (object) $fields,
			'active' => !$user->isUnpublished(),
			'roles' => array_values(array_filter($user->roles->explode('name'), fn($name) => $name !== 'guest')),
			'created' => date('c', $user->created),
			'modified' => date('c', $user->modified),
			'isSelf' => $isSelf,
			'access' => [
				'edit' => $editable,
				'roles' => $editable && !$isSelf,
				'delete' => $this->deleteable($user),
			],
		];
		if ($withRoles) $data['assignableRoles'] = array_keys($this->assignableRoles($user));
		return $data;
	}

	/**
	 * Create a user
	 *
	 * @param array $data Validated values: email, name (optional: made from the email),
	 *   profile fields, password, roles (names), active
	 * @return User
	 * @throws ApiRouterException 422 when a value can't be used
	 *
	 */
	public function create(array $data): User {
		$users = $this->wire()->users;
		$user = $users->newUser();
		$name = (string) ($data['name'] ?? '');
		$user->name = $name !== '' ? $name : $this->uniqueName((string) $data['email']);
		$this->apply($user, $data, true);
		$users->save($user);
		// Fresh from the database: created/modified are set by the save
		$fresh = $this->wire()->pages->getFresh($user->id);
		return $fresh instanceof User ? $fresh : $user;
	}

	/**
	 * Change a user: only the keys in $data
	 *
	 * @param User $user
	 * @param array $data Validated values (see create())
	 * @return User
	 * @throws ApiRouterException 422 when a value can't be used (own roles, status or password)
	 *
	 */
	public function update(User $user, array $data): User {
		if ($user->id === $this->wire()->user->id) {
			$errors = [];
			if (array_key_exists('roles', $data)) $errors['roles'] = $this->t($this->_('You can\'t change your own roles'));
			if (array_key_exists('active', $data)) $errors['active'] = $this->t($this->_('You can\'t deactivate yourself'));
			if (!empty($data['password'])) $errors['password'] = $this->t($this->_('You can\'t change your own password here'));
			if ($errors) throw new ApiRouterException($this->t($this->_('Validation failed')), 422, $errors);
		}
		$user->of(false);
		if (array_key_exists('name', $data) && $data['name'] !== null && $data['name'] !== '') $user->name = $data['name'];
		$this->apply($user, $data, false);
		$this->wire()->users->save($user);
		return $user;
	}

	/**
	 * Delete a user (permanently: ProcessWire has no trash for users)
	 *
	 * Pages they created keep working; their createdUser/modifiedUser become unknown.
	 *
	 * @param User $user
	 *
	 */
	public function delete(User $user): void {
		$this->wire()->users->delete($user);
	}

	/**
	 * How a user's AI apps and scripts connect: OAuth connections (Oauth module, when
	 * installed) and whether they have a personal API key (Auth, when the api_key field is
	 * on the user template)
	 *
	 * @param User $user
	 * @return array{oauth: bool, apps: array[], apiKey: array{available: bool, active: bool}}
	 *
	 */
	public function connections(User $user): array {
		$modules = $this->wire()->modules;
		$oauth = $modules->isInstalled('Oauth');
		/** @var Auth $auth */
		$auth = $modules->get('Auth');
		$available = (bool) $user->template->fieldgroup->hasField(Auth::apiKeyField);
		return [
			'oauth' => $oauth,
			'apps' => $oauth ? $modules->get('Oauth')->connections(false, $user) : [],
			'apiKey' => ['available' => $available, 'active' => $available && $auth->hasApiKey($user)],
		];
	}

	/**
	 * Disconnect one of the user's OAuth apps (the caller checked editable())
	 *
	 * @param User $user
	 * @param int $id Connection id from connections()
	 * @return bool False when the user has no such connection or Oauth isn't installed
	 *
	 */
	public function disconnect(User $user, int $id): bool {
		$modules = $this->wire()->modules;
		return $modules->isInstalled('Oauth') && $modules->get('Oauth')->disconnect($id, $user);
	}

	/**
	 * Names of the profile fields the user template has
	 *
	 * @param string[]|null $only
	 * @return string[]
	 *
	 */
	public function profileFieldNames(?array $only = null): array {
		$template = $this->wire()->users->getTemplate();
		$names = array_filter(self::profileFields, fn($name) => $template && $template->hasField($name));
		return array_values($only === null ? $names : array_intersect($names, $only));
	}

	/**
	 * Validation rules for create (POST) or update (PATCH)
	 *
	 * @param bool $create
	 * @param User|null $user The user being changed (update)
	 * @return array
	 *
	 */
	public function rules(bool $create, ?User $user = null): array {
		$users = $this->wire()->users;
		$sanitizer = $this->wire()->sanitizer;
		$id = $user ? $user->id : 0;
		$presence = $create ? 'required' : 'sometimes|required';
		$optional = $create ? 'nullable' : 'sometimes|nullable';
		// The validator rebinds closures ($this is its rule there): capture what they use
		$messages = [
			'email' => $this->t($this->_('Another user has this email address')),
			'name' => $this->t($this->_('Another user has this user name')),
			'password' => $this->t($this->_('Use at least one letter and one digit')),
		];

		$uniqueEmail = function ($value) use ($users, $sanitizer, $id, $messages) {
			$other = $users->get('include=all, email=' . $sanitizer->selectorValue($sanitizer->email((string) $value)));
			return !$other->id || $other->id === $id ?: $messages['email'];
		};
		$uniqueName = function ($value) use ($users, $sanitizer, $id, $messages) {
			$other = $users->get('include=all, name=' . $sanitizer->pageName((string) $value));
			return !$other->id || $other->id === $id ?: $messages['name'];
		};
		$strongPassword = fn($value) => (preg_match('/\pL/u', (string) $value) && preg_match('/\d/', (string) $value))
			?: $messages['password'];

		$rules = [
			'email' => [...explode('|', $presence), 'email', 'max:255', $uniqueEmail],
			'name' => [...explode('|', $optional), 'string', 'min:2', 'max:128', 'regex:/^[a-z0-9][a-z0-9._-]*$/', $uniqueName],
			// Update: empty or missing keeps the current password
			'password' => [...explode('|', $create ? 'required' : 'sometimes|nullable'), 'string', 'min:' . self::passwordMinLength, 'max:128', $strongPassword],
			'roles' => [...explode('|', $create ? 'nullable' : 'sometimes'), 'array'],
			'roles.*' => ['string'],
			'active' => [...explode('|', $create ? 'default:1' : 'sometimes'), 'boolean'],
		];
		foreach ($this->profileFieldNames() as $name) {
			$rules[$name] = [...explode('|', $optional), 'string', 'max:' . ($name === 'phone' ? 30 : 100)];
		}
		if (isset($rules['phone'])) $rules['phone'][] = 'regex:/^\+?[0-9 ()\.\/-]{3,30}$/';
		return $rules;
	}

	/**
	 * Set validated values on a user
	 *
	 * @param User $user
	 * @param array $data
	 * @param bool $create
	 * @throws ApiRouterException 422 for a role the current user may not give
	 *
	 */
	protected function apply(User $user, array $data, bool $create): void {
		if (array_key_exists('email', $data)) $user->email = $this->wire()->sanitizer->email((string) $data['email']);
		foreach ($this->profileFieldNames() as $name) {
			if (array_key_exists($name, $data)) $user->set($name, trim((string) $data[$name]));
		}
		if (!empty($data['password'])) $user->pass = (string) $data['password'];
		if (array_key_exists('active', $data) && $data['active'] !== null) {
			$data['active'] ? $user->removeStatus(Page::statusUnpublished) : $user->addStatus(Page::statusUnpublished);
		}
		if (array_key_exists('roles', $data) && ($create || $data['roles'] !== null)) {
			$this->applyRoles($user, (array) ($data['roles'] ?? []), $create);
		}
	}

	/**
	 * Give the user exactly these roles among those the current user may give; other roles
	 * (superuser, roles the current user can't give) stay as they are
	 *
	 * @param User $user
	 * @param string[] $names
	 * @param bool $create
	 * @throws ApiRouterException 422 for a role that doesn't exist or may not be given
	 *
	 */
	protected function applyRoles(User $user, array $names, bool $create): void {
		$assignable = $this->assignableRoles($create ? null : $user);
		$names = array_values(array_unique(array_map('strval', $names)));
		foreach ($names as $name) {
			if (!isset($assignable[$name])) {
				throw new ApiRouterException($this->t($this->_('Validation failed')), 422, [
					'roles' => sprintf($this->t($this->_('You can\'t give the role %s')), $name),
				]);
			}
		}
		foreach ($assignable as $name => $role) {
			$want = in_array($name, $names, true);
			if ($want && !$user->hasRole($role)) $user->addRole($role);
			if (!$want && $user->hasRole($role)) $user->removeRole($role);
		}
	}

	/**
	 * Translated text for JSON: _() returns entity-encoded text, meant for HTML. Wrap the
	 * _() call (`$this->t($this->_('…'))`) so the translation parser still finds the string.
	 *
	 * @param string $text
	 * @return string
	 *
	 */
	protected function t(string $text): string {
		return $this->wire()->sanitizer->unentities($text);
	}

	/**
	 * A user name made from an email address that no user has yet: anna.smith, anna.smith-2…
	 *
	 * @param string $email
	 * @return string
	 *
	 */
	protected function uniqueName(string $email): string {
		$sanitizer = $this->wire()->sanitizer;
		$base = $sanitizer->pageName(strtolower(strstr($email, '@', true) ?: $email), Sanitizer::translate) ?: 'user';
		$base = substr(trim($base, '-._'), 0, 100) ?: 'user';
		$name = $base;
		for ($n = 2; $this->wire()->users->get("include=all, name=$name")->id; $n++) $name = "$base-$n";
		return $name;
	}
}
