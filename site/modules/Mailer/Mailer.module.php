<?php

namespace ProcessWire;

require_once __DIR__ . '/MailerMessage.php';

/**
 * Mailer
 *
 * Composes emails from PHP/HTML templates (subject, layout, inlined CSS, plain-text version,
 * attachments) and sends them through whatever WireMail module is installed (core mail(),
 * WireMailTransport, …). Utility module: no schema, no endpoints. It does not deliver mail itself:
 * SMTP or an email provider is a separate WireMail module.
 *
 *   Mailer.module.php    module class (this file): templates, rendering, sending, helpers
 *   MailerMessage.php    one email being composed (to, attachments, send())
 *   Mailer.config.php    settings: sender, brand, formats, redirect, previews
 *   composer.json        tijsverkoyen/css-to-inline-styles, used only to update vendor/
 *   vendor/              CSS inliner, committed
 *   templates/           built-in templates: _layout, default, invoice, offer, password-reset, user-invite
 *
 * Usage
 * ─────────────────────────────────────────────────────────────────────
 *   $mailer = $modules->get('Mailer');
 *   $mailer->template('invoice', $data)
 *       ->to($client->email, $client->title)
 *       ->attachPdf('invoice', $data, "Invoice-{$data['number']}.pdf")
 *       ->send();
 *
 *   $mailer->email()->to($email)->subject('Hi')->html('<p>Hello</p>')->send();
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property string $fromEmail Sender address (empty: $config->wireMail('from') or the transport's default)
 * @property string $fromName Sender name
 * @property string $replyTo Default Reply-To address
 * @property string $brandName Name in the email header and sign-off (company or app name)
 * @property string $brandUrl Link of the header name/logo
 * @property string $logo Absolute URL of the logo image (empty: brand name as text)
 * @property string $accentColor Hex color of buttons and links, e.g. '#18181b'
 * @property string $footer Footer text (address, legal info), plain text, line breaks kept
 * @property string $dateFormat PHP date() format used by date()
 * @property string $decimalPoint Decimal point used by number() and money()
 * @property string $thousandsSep Thousands separator used by number() and money()
 * @property string $redirectTo Send every email to this address instead (staging, testing)
 * @property bool|int $log Write each sent email to the "mailer" log
 *
 */
class Mailer extends WireData implements Module, ConfigurableModule {

	/**
	 * Names a template can't receive as variables from $data: they are its outputs or the helpers
	 *
	 */
	const reservedVars = ['mailer', 'data', 'subject', 'preheader', 'layout', 'text', 'content', 'brand'];

	public static function getModuleInfo(): array {
		return [
			'title' => 'Mailer',
			'version' => 101,
			'summary' => 'Emails from PHP/HTML templates (layout, inlined CSS, text version, attachments) sent through the installed WireMail module',
			'author' => 'Ivan Milincic',
			'icon' => 'envelope-o',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2'],
		];
	}

	/**
	 * Apply $config->Mailer overrides (per environment, e.g. redirectTo on staging)
	 *
	 */
	public function init(): void {
		$overrides = $this->wire()->config->get('Mailer');
		if (is_array($overrides)) {
			foreach ($overrides as $key => $value) $this->set($key, $value);
		}
	}

	// ── Composing ──────────────────────────────────────────────────────────

	/**
	 * Start an email from a template
	 *
	 * @param string $template Template name ('invoice': site/mail/invoice.php, else templates/invoice.php) or path to a .php file
	 * @param array $data Variables for the template
	 * @return MailerMessage
	 *
	 */
	public function template(string $template, array $data = []): MailerMessage {
		$this->templateFile($template); // fail early on a wrong name
		return $this->email()->setTemplate($template, $data);
	}

	/**
	 * Start an email without a template: set its content with html() or text()
	 *
	 * @return MailerMessage
	 *
	 */
	public function email(): MailerMessage {
		return $this->wire(new MailerMessage($this));
	}

	// ── Rendering ──────────────────────────────────────────────────────────

	/**
	 * Render a template to the parts of an email, without sending
	 *
	 * @param string $template Template name or path
	 * @param array $data Variables for the template
	 * @return array `subject`, `preheader`, `html` (full document, CSS inlined), `text`
	 *
	 */
	public function render(string $template, array $data = []): array {
		$out = $this->renderTemplate($template, $data);
		return $this->finish($out['content'], [
			'subject' => $out['subject'],
			'preheader' => $out['preheader'],
			'layout' => $out['layout'],
			'text' => $out['text'],
			'data' => $data,
		]);
	}

	/**
	 * Run a template file and collect what it outputs and sets
	 *
	 * The template gets each key of `$data` as a variable (except the reserved names),
	 * `$data`, `$mailer` (this module), `$brand` and the ProcessWire API variables. It outputs
	 * the body HTML and may set `$subject`, `$preheader`, `$layout` (layout name, or false for
	 * none) and `$text` (plain-text version; generated from the HTML when not set).
	 *
	 * @param string $template Template name or path
	 * @param array $data
	 * @param array $vars Extra variables that override everything else (the layout gets `content`, `subject`, `preheader`)
	 * @return array `content`, `subject`, `preheader`, `layout`, `text` (null when not set)
	 *
	 */
	public function ___renderTemplate(string $template, array $data = [], array $vars = []): array {
		$file = $this->templateFile($template);
		$vars = $this->templateVars($data, $vars);
		return (static function (string $__file, array $__vars): array {
			extract($__vars);
			ob_start();
			try {
				include $__file;
			} catch (\Throwable $e) {
				ob_end_clean();
				throw $e;
			}
			return [
				'content' => (string) ob_get_clean(),
				'subject' => isset($subject) ? (string) $subject : null,
				'preheader' => isset($preheader) ? (string) $preheader : null,
				'layout' => $layout ?? null,
				'text' => isset($text) ? (string) $text : null,
			];
		})($file, $vars);
	}

	/**
	 * Render a partial or other template to HTML only (for use inside templates)
	 *
	 * @param string $template Template name ('_summary') or path
	 * @param array $data
	 * @return string
	 *
	 */
	public function partial(string $template, array $data = []): string {
		return $this->renderTemplate($template, $data)['content'];
	}

	/**
	 * Wrap body HTML in the layout, inline the CSS and build the text version
	 *
	 * @param string $content Body HTML
	 * @param array $options `subject`, `preheader`, `layout` (name, path, false for none, null for _layout),
	 *  `text` (plain text; generated when null), `data` (passed to the layout)
	 * @return array `subject`, `preheader`, `html`, `text`
	 *
	 */
	public function finish(string $content, array $options = []): array {
		$subject = (string) ($options['subject'] ?? '');
		$preheader = (string) ($options['preheader'] ?? '');
		$layout = $options['layout'] ?? null;
		$data = $options['data'] ?? [];

		if ($layout === false || $layout === '') {
			$html = $content;
		} else {
			$html = $this->renderTemplate(is_string($layout) ? $layout : '_layout', $data, [
				'content' => $content,
				'subject' => $subject,
				'preheader' => $preheader,
			])['content'];
		}
		if (stripos($html, '<style') !== false) $html = $this->inlineCss($html);

		$text = $options['text'] ?? null;
		if ($text === null) {
			$text = $this->htmlToText($content);
			$footer = $this->footerText();
			if ($footer !== '') $text .= "\n\n-- \n" . $footer;
		}

		return [
			'subject' => $subject,
			'preheader' => $preheader,
			'html' => $html,
			'text' => trim($text) . "\n",
		];
	}

	/**
	 * Copy the CSS of <style> elements into style attributes (email clients ignore most <style>)
	 *
	 * The <style> elements stay, for clients that do read them (media queries).
	 *
	 * @param string $html Full HTML document
	 * @return string
	 *
	 */
	public function inlineCss(string $html): string {
		$this->loadVendor();
		$inliner = new \TijsVerkoyen\CssToInlineStyles\CssToInlineStyles();
		return $inliner->convert($html);
	}

	/**
	 * Plain-text version of body HTML (links as "label (url)", lists with bullets)
	 *
	 * @param string $html
	 * @return string
	 *
	 */
	public function ___htmlToText(string $html): string {
		// Drop the hidden preheader and anything marked as HTML-only
		$html = preg_replace('#<(\w+)[^>]*\bdata-text="?off"?[^>]*>.*?</\1>#si', '', $html) ?? $html;
		// Tables (summary, buttons): one line per row, "label: value"
		$html = preg_replace(
			['#</t[dh]>\s*<t[dh][^>]*>#i', '#<table[^>]*>#i', '#</table>#i', '#</tr>#i'],
			[': ', '<p>', '</p>', '<br>'],
			$html,
		) ?? $html;
		$text = $this->wire()->sanitizer->getTextTools()->markupToText($html, [
			'linksToUrls' => true,
			'underlineHeadlines' => false,
			'uppercaseHeadlines' => false,
		]);
		// "https://x (https://x)" when the link text is the URL itself
		$text = preg_replace('#(\S+) \(\1\)#', '$1', $text) ?? $text;
		return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
	}

	/**
	 * Footer setting as plain text
	 *
	 * @return string
	 *
	 */
	public function footerText(): string {
		return trim((string) $this->footer);
	}

	/**
	 * Variables for a template: API variables, $data keys, helpers, then $vars
	 *
	 */
	protected function templateVars(array $data, array $vars = []): array {
		$all = $this->wire('all')->getArray();
		foreach ($data as $key => $value) {
			if (!is_string($key) || in_array($key, self::reservedVars, true)) continue;
			if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) $all[$key] = $value;
		}
		$all['data'] = $data;
		$all['mailer'] = $this;
		$all['brand'] = $this->brand();
		return array_merge($all, $vars);
	}

	// ── Sending ────────────────────────────────────────────────────────────

	/**
	 * Send a composed message through the installed WireMail module
	 *
	 * Called by MailerMessage::send(). Hook after it to record sent emails on a record.
	 *
	 * @param MailerMessage $message
	 * @return int Number of recipients the transport accepted (0 on failure)
	 * @throws WireException When the message has no recipient, or cc/bcc are not supported by the transport
	 *
	 */
	public function ___send(MailerMessage $message): int {
		$to = $message->getRecipients('to');
		$cc = $message->getRecipients('cc');
		$bcc = $message->getRecipients('bcc');
		if (!count($to)) throw new WireException('Mailer: the message has no recipient');

		$parts = $message->render();
		$subject = $parts['subject'];
		$redirect = trim((string) $this->redirectTo);
		$redirected = '';
		if ($redirect !== '') {
			$redirected = implode(', ', array_keys($to + $cc + $bcc));
			$subject = "[→ $redirected] $subject";
			$to = [$redirect => ''];
			$cc = [];
			$bcc = [];
		}

		$mail = $this->wire()->mail->new();
		foreach ($to as $email => $name) $mail->to($email, $name === '' ? null : $name);
		$this->addCopies($mail, 'cc', $cc);
		$this->addCopies($mail, 'bcc', $bcc);

		$from = $message->getFrom() ?: (string) $this->fromEmail;
		$fromName = $message->getFromName() ?: (string) $this->fromName;
		if ($from !== '') $mail->from($from);
		if ($fromName !== '') $mail->fromName($fromName);
		$replyTo = $message->getReplyTo() ?: (string) $this->replyTo;
		if ($replyTo !== '') $mail->replyTo($replyTo, $message->getReplyToName() ?: null);

		$mail->subject($subject);
		$mail->body($parts['text']);
		if ($parts['html'] !== '') $mail->bodyHTML($parts['html']);
		foreach ($message->getHeaders() as $key => $value) $mail->header($key, $value);
		if ($redirected !== '') $mail->header('X-Mailer-Original-To', $redirected);

		$files = $message->attachmentFiles();
		try {
			foreach ($files as [$file, $name]) $mail->attachment($file, $name);
			$sent = (int) $mail->send();
		} finally {
			$message->cleanup();
		}

		if ($this->log) {
			$this->wire()->log->save('mailer', sprintf(
				'%s · %s → %s%s · %s%s%s',
				$sent ? 'sent' : 'FAILED',
				$message->getTemplate() ?: '(no template)',
				implode(', ', array_keys($to)),
				$redirected !== '' ? " (redirected from $redirected)" : '',
				$parts['subject'],
				count($files) ? ' · ' . count($files) . ' attachment(s)' : '',
				!$sent && method_exists($mail, 'getErrors') ? ' · ' . implode('; ', $mail->getErrors()) : '',
			));
		}
		return $sent;
	}

	/**
	 * Add Cc/Bcc recipients: the transport's cc()/bcc() method, or headers for core WireMail (PHP mail())
	 *
	 */
	protected function addCopies(WireMail $mail, string $type, array $recipients): void {
		if (!count($recipients)) return;
		if (method_exists($mail, $type)) {
			foreach ($recipients as $email => $name) $mail->$type($email, $name === '' ? null : $name);
			return;
		}
		if ($mail->className() === 'WireMail') {
			$list = [];
			foreach ($recipients as $email => $name) $list[] = $name === '' ? $email : "$name <$email>";
			$mail->header(ucfirst($type), implode(', ', $list));
			return;
		}
		throw new WireException("Mailer: the installed mail module ({$mail->className()}) does not support $type");
	}

	// ── Templates ──────────────────────────────────────────────────────────

	/**
	 * Resolve a template name or path to a file
	 *
	 * A value with a `/` or ending in `.php` is a file path. A name is looked up in
	 * `site/mail/{name}.php` (site templates, which override built-ins) and then in this
	 * module's `templates/{name}.php`.
	 *
	 * @param string $template
	 * @return string Absolute file path
	 * @throws WireException When no file is found
	 *
	 */
	public function templateFile(string $template): string {
		if (str_contains($template, '/') || str_ends_with($template, '.php')) {
			if (is_file($template)) return $template;
			throw new WireException("Mailer: template file not found: $template");
		}
		if (!preg_match('/^[a-zA-Z0-9_-]+$/', $template)) {
			throw new WireException("Mailer: invalid template name: $template");
		}
		foreach ($this->templateDirs() as $dir) {
			if (is_file("$dir$template.php")) return "$dir$template.php";
		}
		throw new WireException("Mailer: template not found: $template");
	}

	/**
	 * Names of available templates (site/mail/ and built-in), without partials starting with `_`
	 * and sample data files (`{name}.sample.php`)
	 *
	 * @return array Name => file path
	 *
	 */
	public function templates(): array {
		$templates = [];
		foreach ($this->templateDirs() as $dir) {
			foreach (glob($dir . '*.php') ?: [] as $file) {
				$name = basename($file, '.php');
				if ($name[0] === '_' || str_contains($name, '.') || isset($templates[$name])) continue;
				$templates[$name] = $file;
			}
		}
		ksort($templates);
		return $templates;
	}

	/**
	 * Folders searched for template names, highest priority first
	 *
	 * @return array
	 *
	 */
	public function templateDirs(): array {
		return [
			$this->wire()->config->paths->site . 'mail/',
			__DIR__ . '/templates/',
		];
	}

	/**
	 * Sample data for a template, from `{name}.sample.php` next to the template file
	 *
	 * @param string $template Template name or path
	 * @return array Empty array when the template has no sample file
	 *
	 */
	public function sampleData(string $template): array {
		$file = preg_replace('/\.php$/', '.sample.php', $this->templateFile($template));
		if (!is_file($file)) return [];
		$data = (static fn(string $__file) => include $__file)($file);
		return is_array($data) ? $data : [];
	}

	// ── Template helpers ───────────────────────────────────────────────────

	/**
	 * Brand settings for the layout and sign-offs
	 *
	 * @return array `name`, `url`, `logo`, `accent`, `footer`
	 *
	 */
	public function brand(): array {
		$accent = (string) $this->accentColor;
		return [
			'name' => (string) ($this->brandName ?: $this->fromName ?: $this->wire()->config->httpHost),
			'url' => (string) $this->brandUrl,
			'logo' => (string) $this->logo,
			'accent' => preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $accent) ? $accent : '#18181b',
			'footer' => $this->footerText(),
		];
	}

	/**
	 * A button link (table markup, works in Outlook)
	 *
	 * @param string $url Absolute URL
	 * @param string $label
	 * @return string
	 *
	 */
	public function button(string $url, string $label): string {
		$accent = $this->brand()['accent'];
		return '<table role="presentation" class="button" cellpadding="0" cellspacing="0" border="0"><tr>'
			. '<td class="button-cell" style="background-color: ' . $accent . ';">'
			. '<a href="' . $this->e($url) . '" class="button-link" style="background-color: ' . $accent . '; border-color: ' . $accent . ';">'
			. $this->e($label) . '</a></td></tr></table>';
	}

	/**
	 * Key/value summary box (invoice number, total, due date…). Empty values are skipped.
	 *
	 * @param array $rows Label => value (values are escaped)
	 * @param string|null $strong Label of the row to emphasize (e.g. the total)
	 * @return string
	 *
	 */
	public function summary(array $rows, ?string $strong = null): string {
		$html = '';
		foreach ($rows as $label => $value) {
			if ($value === null || $value === '') continue;
			$class = $label === $strong ? ' class="strong"' : '';
			$html .= '<tr' . $class . '><td class="summary-label">' . $this->e($label) . '</td>'
				. '<td class="summary-value">' . $this->e($value) . '</td></tr>';
		}
		return $html === '' ? '' : '<table role="presentation" class="summary" cellpadding="0" cellspacing="0" border="0">' . $html . '</table>';
	}

	/**
	 * HTML-escape a value for templates
	 *
	 * @param mixed $value
	 * @return string
	 *
	 */
	public function e(mixed $value): string {
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * Escape a multi-line value and keep its line breaks
	 *
	 * @param mixed $value
	 * @return string
	 *
	 */
	public function lines(mixed $value): string {
		return nl2br($this->e(trim((string) $value)), false);
	}

	/**
	 * Escape plain text and turn blank-line-separated blocks into paragraphs
	 *
	 * @param mixed $value
	 * @return string
	 *
	 */
	public function paragraphs(mixed $value): string {
		$blocks = preg_split("/\R{2,}/", trim((string) $value)) ?: [];
		$html = '';
		foreach ($blocks as $block) {
			if (trim($block) !== '') $html .= '<p>' . $this->lines($block) . "</p>\n";
		}
		return $html;
	}

	/**
	 * Format a number with the configured separators
	 *
	 * @param float|int|string|null $value
	 * @param int $decimals
	 * @return string
	 *
	 */
	public function number(float|int|string|null $value, int $decimals = 2): string {
		return number_format((float) $value, $decimals, $this->decimalPoint ?? ',', $this->thousandsSep ?? '.');
	}

	/**
	 * Format an amount with an optional currency code or symbol after it
	 *
	 * @param float|int|string|null $value
	 * @param string $currency e.g. 'EUR', 'RSD', '€'
	 * @return string
	 *
	 */
	public function money(float|int|string|null $value, string $currency = ''): string {
		$amount = $this->number($value, 2);
		return $currency === '' ? $amount : "$amount $currency";
	}

	/**
	 * Format a date (timestamp, date string or DateTimeInterface) with the configured format
	 *
	 * @param int|string|\DateTimeInterface|null $value Empty value returns ''
	 * @param string|null $format PHP date() format, default: module setting
	 * @return string
	 *
	 */
	public function date(int|string|\DateTimeInterface|null $value, ?string $format = null): string {
		if ($value === null || $value === '' || $value === 0) return '';
		$format = $format ?: ($this->dateFormat ?: 'd.m.Y');
		if ($value instanceof \DateTimeInterface) return $value->format($format);
		$ts = is_int($value) || ctype_digit($value) ? (int) $value : strtotime($value);
		return $ts === false ? (string) $value : date($format, $ts);
	}

	/**
	 * Total of an invoice/offer $data array: `totals['total']`, else computed from `items` by the Pdf module
	 *
	 * @param array $data Same shape as the Pdf invoice/offer data
	 * @return float|null Null when there is neither
	 *
	 */
	public function documentTotal(array $data): ?float {
		if (isset($data['totals']['total'])) return (float) $data['totals']['total'];
		if (empty($data['items']) || !$this->wire()->modules->isInstalled('Pdf')) return null;
		return (float) $this->wire()->modules->get('Pdf')->totals($data['items'], (string) ($data['currency'] ?? ''))['total'];
	}

	/**
	 * Load the CSS inliner from this module's vendor folder
	 *
	 * @throws WireException When vendor/ is missing
	 *
	 */
	protected function loadVendor(): void {
		if (class_exists(\TijsVerkoyen\CssToInlineStyles\CssToInlineStyles::class)) return;
		$autoload = __DIR__ . '/vendor/autoload.php';
		if (!is_file($autoload)) {
			throw new WireException('Mailer: the CSS inliner is missing from site/modules/Mailer/vendor/.');
		}
		require_once $autoload;
	}
}
