<?php

namespace ProcessWire;

use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * WireMailTransport
 *
 * Delivers every WireMail email (wireMail(), $mail, the Mailer module, core and third-party
 * modules) through Symfony Mailer: SMTP, Amazon SES or Resend. Credentials for each are saved
 * in the module settings; the "service" setting picks the one in use.
 *
 *   WireMailTransport.module.php   WireMail subclass (this file): cc(), bcc(), ___send(), dsn()
 *   WireMailTransport.config.php   settings page: active service, credentials, sendSingle, test email
 *   composer.json                  symfony/mailer + amazon-mailer + resend-mailer, used only to update vendor/
 *   vendor/                        committed
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property string $service Active service: 'native' (PHP sendmail_path), 'smtp', 'ses', 'resend' or 'null' (send nothing)
 * @property string $smtpHost
 * @property int|string $smtpPort
 * @property string $smtpEncryption 'starttls' (required), 'ssl' (implicit TLS, usually port 465) or 'none'
 * @property string $smtpUser
 * @property string $smtpPassword Secret: never shown in the admin
 * @property string $sesAccessKey
 * @property string $sesSecretKey Secret: never shown in the admin
 * @property string $sesRegion e.g. 'eu-central-1'
 * @property string $resendApiKey Secret: never shown in the admin
 * @property bool|int $sendSingle Send a separate message to each To recipient (they don't see each other); Cc/Bcc go with the first
 *
 */
class WireMailTransport extends WireMail implements Module, ConfigurableModule {

	/** @var TransportInterface[] Transports by DSN, reused within a request (one SMTP connection) */
	protected static array $transports = [];

	/** @var array Cc and Bcc recipients: email => name */
	protected array $copies = ['cc' => [], 'bcc' => []];

	/** @var string[] Errors of the last send() */
	protected array $sendErrors = [];

	public static function getModuleInfo(): array {
		return [
			'title' => 'WireMail Transport',
			'version' => 101,
			'summary' => 'Sends all WireMail email through SMTP, Amazon SES or Resend (Symfony Mailer), chosen in the module settings',
			'author' => 'Ivan Milincic',
			'icon' => 'paper-plane',
			'singular' => false,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2'],
		];
	}

	// ── Recipients ─────────────────────────────────────────────────────────

	/**
	 * Add Cc recipients (same formats as to(); null clears)
	 *
	 * @param string|array|null $email
	 * @param string|null $name
	 * @return $this
	 *
	 */
	public function cc($email = null, $name = null): static {
		return $this->addCopies('cc', $email, $name);
	}

	/**
	 * Add Bcc recipients (same formats as to(); null clears)
	 *
	 * @param string|array|null $email
	 * @param string|null $name
	 * @return $this
	 *
	 */
	public function bcc($email = null, $name = null): static {
		return $this->addCopies('bcc', $email, $name);
	}

	protected function addCopies(string $type, string|array|null $email, ?string $name): static {
		if ($email === null) {
			$this->copies[$type] = [];
			return $this;
		}
		$list = is_array($email) ? $email : explode(',', $email);
		foreach ($list as $key => $value) {
			// [email => name], [email], or "Name <email>"
			$address = is_int($key) ? (string) $value : (string) $key;
			$toName = is_int($key) ? ($name ?? '') : (string) $value;
			if (is_int($key) && preg_match('/^(.*)<([^>]+)>\s*$/', trim($address), $m)) {
				$address = $m[2];
				$toName = trim(trim($m[1]), '"');
			}
			$address = $this->sanitizeEmail($address);
			if ($address !== '') $this->copies[$type][$address] = $toName;
		}
		return $this;
	}

	/**
	 * Cc or Bcc recipients
	 *
	 * @param string $type 'cc' or 'bcc'
	 * @return array email => name
	 *
	 */
	public function getCopies(string $type): array {
		return $this->copies[$type] ?? [];
	}

	// ── Sending ────────────────────────────────────────────────────────────

	/**
	 * Send the email through the configured transport
	 *
	 * @return int Number of To recipients sent to, 0 on failure (see getErrors() and the wiremail log)
	 *
	 */
	public function ___send() {
		$this->sendErrors = [];
		$to = $this->get('to');
		if (!count($to)) {
			$this->sendError('No recipient');
			return 0;
		}

		try {
			$transport = $this->transport();
			$email = $this->buildEmail();
		} catch (\Throwable $e) {
			$this->sendError($e->getMessage());
			return 0;
		}

		$toNames = $this->get('toName');
		$batches = $this->sendSingle ? array_map(fn($address) => [$address], array_values($to)) : [array_values($to)];
		$sent = 0;
		foreach ($batches as $i => $batch) {
			$message = clone $email;
			foreach ($batch as $address) $message->addTo(new Address($address, (string) ($toNames[$address] ?? '')));
			if ($i === 0) {
				foreach ($this->copies['cc'] as $address => $name) $message->addCc(new Address($address, $name));
				foreach ($this->copies['bcc'] as $address => $name) $message->addBcc(new Address($address, $name));
			}
			try {
				$transport->send($message);
				$sent += count($batch);
			} catch (\Throwable $e) {
				$this->sendError(implode(', ', $batch) . ': ' . $e->getMessage());
			}
		}
		return $sent;
	}

	/**
	 * Errors of the last send()
	 *
	 * @return string[]
	 *
	 */
	public function getErrors(): array {
		return $this->sendErrors;
	}

	/**
	 * The email without recipients, from this WireMail's data
	 *
	 */
	protected function buildEmail(): Email {
		$config = $this->wire()->config;
		$settings = is_array($config->wireMail) ? $config->wireMail : [];

		// Same sender fallbacks as core WireMail
		$from = (string) $this->get('from');
		$fromName = (string) $this->get('fromName');
		if ($from === '' && !empty($settings['from'])) $from = (string) $settings['from'];
		if ($from === '') $from = (string) $config->adminEmail;
		if ($from === '') $from = 'processwire@' . preg_replace('/:\d+$/', '', (string) $config->httpHost);
		if ($fromName === '' && !empty($settings['fromName'])) $fromName = (string) $settings['fromName'];

		$email = (new Email())
			->from(new Address($from, $fromName))
			->subject((string) $this->get('subject'));

		$replyTo = (string) $this->get('replyTo');
		if ($replyTo !== '') $email->replyTo(new Address($replyTo, (string) $this->get('replyToName')));

		$text = (string) $this->get('body');
		$html = (string) $this->get('bodyHTML');
		if ($html !== '') {
			$email->html($html);
			$email->text($text !== '' ? $text : $this->htmlToText($html));
		} else {
			$email->text($text);
		}

		foreach ($this->get('attachments') as $name => $file) {
			$email->attachFromPath($file, (string) $name);
		}

		foreach ($this->get('header') as $name => $value) {
			$this->addHeader($email, (string) $name, (string) $value);
		}

		return $email;
	}

	/**
	 * Add a header set with header(); address headers become real recipients
	 *
	 */
	protected function addHeader(Email $email, string $name, string $value): void {
		$key = strtolower($name);
		switch ($key) {
			case 'cc':
			case 'bcc':
				$this->addCopies($key, $value, null);
				return;
			case 'reply-to':
				if ($this->get('replyTo') === '') $email->replyTo(Address::create($value));
				return;
			case 'from':
			case 'to':
			case 'subject':
			case 'date':
			case 'message-id':
			case 'mime-version':
			case 'content-type':
			case 'content-transfer-encoding':
				return; // set by Symfony Mailer
			default:
				$email->getHeaders()->addTextHeader($name, $value);
		}
	}

	protected function sendError(string $message): void {
		$this->sendErrors[] = $message;
		$this->wire()->log->save('wiremail', sprintf(
			'%s · to %s · %s · %s',
			$this->maskedDsn(),
			implode(', ', array_keys($this->get('to') ?: [])) ?: '-',
			(string) $this->get('subject'),
			$message,
		));
	}

	// ── Transport ──────────────────────────────────────────────────────────

	/**
	 * Settings that hold secrets (never shown in the admin)
	 *
	 */
	const secretSettings = ['smtpPassword', 'sesSecretKey', 'resendApiKey'];

	/**
	 * Services: name => label
	 *
	 */
	public static function services(): array {
		return [
			'native' => 'Server mail (PHP sendmail_path)',
			'smtp' => 'SMTP (custom server)',
			'ses' => 'Amazon SES',
			'resend' => 'Resend',
			'null' => 'Don\'t send (discard all email)',
		];
	}

	/**
	 * Symfony Mailer DSN of the active service, built from the settings
	 *
	 * @param string|null $service Service name, default: the active one
	 * @return string
	 * @throws WireException When the service is missing a required setting
	 *
	 */
	public function dsn(?string $service = null): string {
		$service ??= (string) ($this->service ?: 'native');
		$enc = fn($value) => rawurlencode(trim((string) $value));
		switch ($service) {
			case 'smtp':
				$host = trim((string) $this->smtpHost);
				if ($host === '') throw new WireException('SMTP host is not set');
				$encryption = (string) ($this->smtpEncryption ?: 'starttls');
				$port = (int) $this->smtpPort ?: ($encryption === 'ssl' ? 465 : 587);
				$auth = '';
				if (trim((string) $this->smtpUser) !== '') {
					$auth = $enc($this->smtpUser) . ((string) $this->smtpPassword !== '' ? ':' . $enc($this->smtpPassword) : '') . '@';
				}
				$query = match ($encryption) {
					'ssl' => '',
					'none' => '?auto_tls=false',
					default => '?require_tls=true',
				};
				return ($encryption === 'ssl' ? 'smtps' : 'smtp') . "://$auth$host:$port$query";
			case 'ses':
				if (trim((string) $this->sesAccessKey) === '' || (string) $this->sesSecretKey === '') {
					throw new WireException('Amazon SES access key or secret key is not set');
				}
				$region = trim((string) $this->sesRegion) ?: 'eu-central-1';
				return 'ses+api://' . $enc($this->sesAccessKey) . ':' . $enc($this->sesSecretKey) . '@default?region=' . $enc($region);
			case 'resend':
				if ((string) $this->resendApiKey === '') throw new WireException('Resend API key is not set');
				return 'resend+api://' . $enc($this->resendApiKey) . '@default';
			case 'null':
				return 'null://null';
			default:
				return 'native://default';
		}
	}

	/**
	 * The DSN with passwords and keys masked, for display and logs
	 *
	 * @param string|null $dsn Default: the DSN in use
	 * @return string
	 *
	 */
	public function maskedDsn(?string $dsn = null): string {
		if ($dsn === null) {
			try {
				$dsn = $this->dsn();
			} catch (\Throwable $e) {
				return $e->getMessage();
			}
		}
		// user:password@ → user:••••@ (SMTP, SES key id); key@ → re_A••••@ (Resend API key: first 4 characters)
		return preg_replace_callback(
			'#//([^:@/\s]*)(?::[^@/\s]*)?@#',
			fn(array $m) => '//' . (str_contains($m[0], ':') ? $m[1] . ':••••' : substr($m[1], 0, 4) . '••••') . '@',
			$dsn,
		) ?? '';
	}

	/**
	 * The Symfony Mailer transport of the active service (created once per request)
	 *
	 * @return TransportInterface
	 * @throws \Throwable When a setting is missing or invalid
	 *
	 */
	public function transport(): TransportInterface {
		$this->loadVendor();
		$dsn = $this->dsn();
		return self::$transports[$dsn] ??= Transport::fromDsn($dsn);
	}

	/**
	 * Load Symfony Mailer from this module's vendor folder
	 *
	 * @throws WireException When vendor/ is missing
	 *
	 */
	protected function loadVendor(): void {
		if (class_exists(Transport::class)) return;
		$autoload = __DIR__ . '/vendor/autoload.php';
		if (!is_file($autoload)) {
			throw new WireException('WireMailTransport: Symfony Mailer is missing from site/modules/WireMailTransport/vendor/.');
		}
		require_once $autoload;
	}
}
