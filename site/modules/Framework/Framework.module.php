<?php

namespace ProcessWire;

/**
 * Framework
 *
 * Glue between Core and P3's front ends (Office, PWA): where they live and the shell data
 * Office needs. Not a feature module: no schema of its own.
 *
 *   Framework.module.php       module class (this file)
 *   Framework.config.php       settings: Office and App (PWA) URLs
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
 *
 */
class Framework extends WireData implements Module, ConfigurableModule {

	public static function getModuleInfo(): array {
		return [
			'title' => 'P3 Framework',
			'version' => 100,
			'summary' => 'Links Core with the Office and App (PWA) front ends',
			'author' => 'Ivan Milincic',
			'icon' => 'cubes',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'ApiRouter', 'AutoloadHooks'],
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
