<?php

namespace ProcessWire;

/**
 * MailerMessage
 *
 * One email being composed. Created by Mailer::template() or Mailer::email(); every setter
 * returns $this for chaining, send() hands it to Mailer::send().
 *
 *   $mailer->template('invoice', $data)
 *       ->to($client->email, $client->title)
 *       ->cc('accounting@client.test')
 *       ->attachPdf('invoice', $data, "Invoice-{$data['number']}.pdf")
 *       ->attachFile($invoice->contract)
 *       ->send();
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class MailerMessage extends Wire {

	protected Mailer $mailer;
	protected string $template = '';
	protected array $data = [];
	protected ?string $content = null;
	protected ?string $text = null;
	protected ?string $subject = null;
	protected ?string $preheader = null;
	protected string|false|null $layout = null;
	protected array $recipients = ['to' => [], 'cc' => [], 'bcc' => []];
	protected string $from = '';
	protected string $fromName = '';
	protected string $replyTo = '';
	protected string $replyToName = '';
	protected array $headers = [];
	/** @var array [file, name, isTemp] */
	protected array $attachments = [];
	protected ?array $rendered = null;

	public function __construct(Mailer $mailer) {
		parent::__construct();
		$this->mailer = $mailer;
	}

	// ── Content ────────────────────────────────────────────────────────────

	/**
	 * Use a template for the content (Mailer::template() calls this)
	 *
	 * @param string $template Template name or path
	 * @param array $data
	 * @return $this
	 *
	 */
	public function setTemplate(string $template, array $data = []): static {
		$this->template = $template;
		$this->data = $data;
		$this->content = null;
		return $this->dirty();
	}

	/**
	 * Body HTML without a template (wrapped in the layout unless layout(false))
	 *
	 * @param string $html
	 * @return $this
	 *
	 */
	public function html(string $html): static {
		$this->content = $html;
		$this->template = '';
		return $this->dirty();
	}

	/**
	 * Plain-text version (default: generated from the HTML). Without html() or a template, the email is text only.
	 *
	 * @param string $text
	 * @return $this
	 *
	 */
	public function text(string $text): static {
		$this->text = $text;
		return $this->dirty();
	}

	/**
	 * Subject (overrides the one the template sets)
	 *
	 * @param string $subject
	 * @return $this
	 *
	 */
	public function subject(string $subject): static {
		$this->subject = $subject;
		return $this->dirty();
	}

	/**
	 * Preview text shown after the subject in inbox lists (overrides the template's)
	 *
	 * @param string $preheader
	 * @return $this
	 *
	 */
	public function preheader(string $preheader): static {
		$this->preheader = $preheader;
		return $this->dirty();
	}

	/**
	 * Layout: a name or path, false for none (the content is the whole HTML), null for the template's choice / _layout
	 *
	 * @param string|false|null $layout
	 * @return $this
	 *
	 */
	public function layout(string|false|null $layout): static {
		$this->layout = $layout;
		return $this->dirty();
	}

	// ── Addresses ──────────────────────────────────────────────────────────

	/**
	 * Add recipients
	 *
	 * @param string|array $email Address, "Name <address>", comma-separated list, list of addresses or [address => name]
	 * @param string|null $name Name for a single address
	 * @return $this
	 *
	 */
	public function to(string|array $email, ?string $name = null): static {
		return $this->addRecipients('to', $email, $name);
	}

	/**
	 * Add Cc recipients (same arguments as to())
	 *
	 * @param string|array $email
	 * @param string|null $name
	 * @return $this
	 *
	 */
	public function cc(string|array $email, ?string $name = null): static {
		return $this->addRecipients('cc', $email, $name);
	}

	/**
	 * Add Bcc recipients (same arguments as to())
	 *
	 * @param string|array $email
	 * @param string|null $name
	 * @return $this
	 *
	 */
	public function bcc(string|array $email, ?string $name = null): static {
		return $this->addRecipients('bcc', $email, $name);
	}

	/**
	 * Sender (default: the module's sender setting)
	 *
	 * @param string $email
	 * @param string|null $name
	 * @return $this
	 *
	 */
	public function from(string $email, ?string $name = null): static {
		[$this->from, $parsedName] = $this->parseAddress($email);
		$this->fromName = $name ?? $parsedName;
		return $this;
	}

	/**
	 * Reply-To address (default: the module's Reply-To setting)
	 *
	 * @param string $email
	 * @param string|null $name
	 * @return $this
	 *
	 */
	public function replyTo(string $email, ?string $name = null): static {
		[$this->replyTo, $parsedName] = $this->parseAddress($email);
		$this->replyToName = $name ?? $parsedName;
		return $this;
	}

	/**
	 * Set a header
	 *
	 * @param string $name
	 * @param string $value
	 * @return $this
	 *
	 */
	public function header(string $name, string $value): static {
		$this->headers[$name] = $value;
		return $this;
	}

	// ── Attachments ────────────────────────────────────────────────────────

	/**
	 * Attach a file
	 *
	 * @param string|Pagefile $file File path or Pagefile (file/image field value)
	 * @param string $name File name shown in the email (default: the file's own)
	 * @return $this
	 * @throws WireException When the file does not exist
	 *
	 */
	public function attachFile(string|Pagefile $file, string $name = ''): static {
		$path = $file instanceof Pagefile ? $file->filename : $file;
		if (!is_file($path)) throw new WireException("Mailer: attachment not found: $path");
		$this->attachments[] = [$path, $name !== '' ? $name : basename($path), false];
		return $this;
	}

	/**
	 * Attach generated content (CSV, ICS, a PDF from elsewhere…)
	 *
	 * @param string $bytes File contents
	 * @param string $name File name shown in the email, e.g. 'report.csv'
	 * @return $this
	 *
	 */
	public function attachData(string $bytes, string $name): static {
		$dir = $this->wire()->config->paths->cache . 'Mailer/' . bin2hex(random_bytes(8)) . '/';
		$this->wire()->files->mkdir($dir, true);
		$safe = $this->wire()->sanitizer->filename($name, true) ?: 'attachment';
		$file = $dir . $safe;
		if (file_put_contents($file, $bytes) === false) throw new WireException("Mailer: cannot write $file");
		$this->attachments[] = [$file, $name, true];
		return $this;
	}

	/**
	 * Render a PDF with the Pdf module and attach it
	 *
	 * @param string $template Pdf template name or path
	 * @param array $data Data for the PDF template
	 * @param string $name File name shown in the email, e.g. 'Invoice-42.pdf'
	 * @param array $options Pdf::render() options
	 * @return $this
	 *
	 */
	public function attachPdf(string $template, array $data, string $name, array $options = []): static {
		$modules = $this->wire()->modules;
		if (!$modules->isInstalled('Pdf')) throw new WireException('Mailer: attachPdf() needs the Pdf module');
		/** @var Pdf $pdf */
		$pdf = $modules->get('Pdf');
		return $this->attachData($pdf->render($template, $data, $options), $name);
	}

	// ── Output ─────────────────────────────────────────────────────────────

	/**
	 * Render the email without sending (for previews and tests)
	 *
	 * @return array `subject`, `preheader`, `html` (empty for a text-only email), `text`
	 *
	 */
	public function render(): array {
		if ($this->rendered !== null) return $this->rendered;

		if ($this->template !== '') {
			$out = $this->mailer->renderTemplate($this->template, $this->data);
			$parts = $this->mailer->finish($out['content'], [
				'subject' => $this->subject ?? $out['subject'],
				'preheader' => $this->preheader ?? $out['preheader'],
				'layout' => $this->layout ?? $out['layout'],
				'text' => $this->text ?? $out['text'],
				'data' => $this->data,
			]);
		} elseif ($this->content !== null) {
			$parts = $this->mailer->finish($this->content, [
				'subject' => $this->subject,
				'preheader' => $this->preheader,
				'layout' => $this->layout,
				'text' => $this->text,
			]);
		} elseif ($this->text !== null) {
			$parts = ['subject' => (string) $this->subject, 'preheader' => '', 'html' => '', 'text' => $this->text];
		} else {
			throw new WireException('Mailer: the message has no content (template, html() or text())');
		}

		if ($parts['subject'] === '') throw new WireException('Mailer: the message has no subject');
		return $this->rendered = $parts;
	}

	/**
	 * Send the email
	 *
	 * @return int Number of recipients the transport accepted (0 on failure, see the mailer log)
	 *
	 */
	public function send(): int {
		return $this->mailer->send($this);
	}

	// ── Getters (for Mailer::send() and hooks) ─────────────────────────────

	/** @return array address => name */
	public function getRecipients(string $type = 'to'): array { return $this->recipients[$type] ?? []; }
	public function getTemplate(): string { return $this->template; }
	public function getData(): array { return $this->data; }
	public function getFrom(): string { return $this->from; }
	public function getFromName(): string { return $this->fromName; }
	public function getReplyTo(): string { return $this->replyTo; }
	public function getReplyToName(): string { return $this->replyToName; }
	public function getHeaders(): array { return $this->headers; }

	/**
	 * Attachments as [file path, display name] pairs
	 *
	 * @return array
	 *
	 */
	public function attachmentFiles(): array {
		return array_map(fn(array $a) => [$a[0], $a[1]], $this->attachments);
	}

	/**
	 * Delete temporary attachment files (after sending)
	 *
	 */
	public function cleanup(): void {
		$files = $this->wire()->files;
		foreach ($this->attachments as $i => [$file, , $isTemp]) {
			if (!$isTemp) continue;
			if (is_file($file)) $files->unlink($file);
			if (is_dir(dirname($file))) $files->rmdir(dirname($file));
			unset($this->attachments[$i]);
		}
	}

	public function __destruct() {
		try {
			$this->cleanup();
		} catch (\Throwable) {
			// ignore: cache cleanup is best effort
		}
	}

	// ── Internals ──────────────────────────────────────────────────────────

	protected function dirty(): static {
		$this->rendered = null;
		return $this;
	}

	protected function addRecipients(string $type, string|array $email, ?string $name): static {
		if (is_string($email)) {
			$list = $name !== null ? [$email => $name] : array_filter(array_map('trim', explode(',', $email)));
		} else {
			$list = $email;
		}
		foreach ($list as $key => $value) {
			if (is_int($key)) {
				[$address, $parsedName] = $this->parseAddress((string) $value);
			} else {
				[$address] = $this->parseAddress($key);
				$parsedName = (string) $value;
			}
			$address = $this->wire()->sanitizer->email($address);
			if ($address === '') throw new WireException("Mailer: invalid email address in $type: " . (is_int($key) ? $value : $key));
			$this->recipients[$type][$address] = $parsedName;
		}
		return $this;
	}

	/**
	 * "Name <address>" → [address, name]
	 *
	 */
	protected function parseAddress(string $value): array {
		$value = trim($value);
		if (preg_match('/^(.*)<([^>]+)>$/', $value, $m)) return [trim($m[2]), trim(trim($m[1]), '"')];
		return [$value, ''];
	}
}
