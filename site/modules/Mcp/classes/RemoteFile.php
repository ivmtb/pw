<?php

namespace Mcp;

use ProcessWire\Wire;
use ProcessWire\WireException;

/**
 * Downloads a file from a public URL for adding to a file or image field
 *
 * Guards against server-side request forgery: only http(s), only hosts that resolve to
 * public IP addresses (the connection is pinned to the checked address, so DNS can't
 * change in between), redirects are followed manually and re-checked, size is capped while
 * downloading, and the extension must be one the field allows.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class RemoteFile extends Wire {

	const maxRedirects = 3;
	const timeout = 20;

	/** Extensions from the Content-Type when the URL has none */
	const mimeExtensions = [
		'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif',
		'application/pdf' => 'pdf', 'text/plain' => 'txt', 'text/csv' => 'csv',
		'application/zip' => 'zip', 'video/mp4' => 'mp4', 'audio/mpeg' => 'mp3',
	];

	/**
	 * Download a URL into a temporary folder
	 *
	 * @param string $url http(s) URL of a public file
	 * @param string[] $extensions Allowed extensions (lowercase, without dot)
	 * @param int $maxBytes Maximum file size
	 * @param string $dir Folder to save into (with trailing slash)
	 * @return string Path of the downloaded file
	 * @throws WireException With a message safe to show to the client
	 */
	public function download(string $url, array $extensions, int $maxBytes, string $dir): string {
		if (!function_exists('curl_init')) throw new WireException('Downloading files needs the PHP curl extension');

		for ($i = 0; $i <= self::maxRedirects; $i++) {
			[$host, $port, $ip] = $this->checkUrl($url);
			$tmp = $dir . 'download-' . bin2hex(random_bytes(6));
			$result = $this->fetch($url, $host, $port, $ip, $tmp, $maxBytes);

			if ($result['location'] !== null) {
				@unlink($tmp);
				$url = $this->resolveLocation($url, $result['location']);
				continue;
			}
			if ($result['status'] < 200 || $result['status'] >= 300) {
				@unlink($tmp);
				throw new WireException("Download failed: HTTP $result[status]");
			}

			$ext = $this->extension($url, $result['type']);
			if ($ext === '' || !in_array($ext, $extensions, true)) {
				@unlink($tmp);
				throw new WireException('File type ' . ($ext ?: 'unknown') . ' is not allowed here. Allowed: ' . implode(', ', $extensions));
			}

			$name = $this->wire()->sanitizer->filename(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME), true) ?: 'file';
			$name = substr(trim($name, '.-_'), 0, 80) ?: 'file';
			$final = $dir . $name . '.' . $ext;
			for ($n = 1; is_file($final); $n++) $final = $dir . "$name-$n.$ext";
			rename($tmp, $final);
			return $final;
		}
		throw new WireException('Too many redirects');
	}

	/**
	 * @return array{0: string, 1: int, 2: string} host, port, public IP to connect to
	 */
	protected function checkUrl(string $url): array {
		$parts = parse_url($url);
		$scheme = strtolower((string) ($parts['scheme'] ?? ''));
		$host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
		if (!in_array($scheme, ['http', 'https'], true) || $host === '') throw new WireException('Only http and https URLs are allowed');
		if (isset($parts['user']) || isset($parts['pass'])) throw new WireException('URLs with credentials are not allowed');
		$port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
		if (!in_array($port, [80, 443, 8080, 8443], true)) throw new WireException('Only the standard web ports are allowed');

		$ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);
		if (!$ips) throw new WireException("Can't resolve host $host");
		foreach ($ips as $ip) {
			if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
				throw new WireException('URLs pointing to private or local addresses are not allowed');
			}
		}
		return [$host, $port, $ips[0]];
	}

	/**
	 * @return string[] IPv4 and IPv6 addresses of the host
	 */
	protected function resolve(string $host): array {
		$ips = [];
		foreach ((array) @dns_get_record($host, DNS_A | DNS_AAAA) as $record) {
			if (isset($record['ip'])) $ips[] = $record['ip'];
			if (isset($record['ipv6'])) $ips[] = $record['ipv6'];
		}
		return array_values(array_unique($ips));
	}

	/**
	 * @return array{status: int, type: string, location: ?string}
	 */
	protected function fetch(string $url, string $host, int $port, string $ip, string $file, int $maxBytes): array {
		$fp = fopen($file, 'wb');
		if (!$fp) throw new WireException('Can not write the temporary file');
		$tooLarge = false;
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_RESOLVE        => [$host . ':' . $port . ':' . (str_contains($ip, ':') ? "[$ip]" : $ip)],
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => self::timeout,
			CURLOPT_USERAGENT      => 'ProcessWire-MCP/1.0',
			CURLOPT_FILE           => $fp,
			CURLOPT_NOPROGRESS     => false,
			CURLOPT_PROGRESSFUNCTION => function ($ch, $total, $now) use ($maxBytes, &$tooLarge) {
				if ($total > $maxBytes || $now > $maxBytes) { $tooLarge = true; return 1; }
				return 0;
			},
		]);
		$ok = curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$type = strtolower(trim(explode(';', (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE))[0]));
		$location = in_array($status, [301, 302, 303, 307, 308], true) ? (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL) : null;
		$error = curl_error($ch);
		curl_close($ch);
		fclose($fp);

		if ($tooLarge) { @unlink($file); throw new WireException('File is larger than ' . round($maxBytes / 1048576, 1) . ' MB'); }
		if ($ok === false) { @unlink($file); throw new WireException('Download failed: ' . ($error ?: 'unknown error')); }
		if ($location === '') $location = null;
		return ['status' => $status, 'type' => $type, 'location' => $location];
	}

	protected function resolveLocation(string $base, string $location): string {
		if (preg_match('~^https?://~i', $location)) return $location;
		$p = parse_url($base);
		$root = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
		if (str_starts_with($location, '/')) return $root . $location;
		return $root . rtrim(dirname($p['path'] ?? '/'), '/') . '/' . $location;
	}

	protected function extension(string $url, string $type): string {
		$ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
		if ($ext === 'jpeg') $ext = 'jpg';
		if ($ext !== '' && preg_match('/^[a-z0-9]{1,8}$/', $ext)) return $ext;
		return self::mimeExtensions[$type] ?? '';
	}
}
