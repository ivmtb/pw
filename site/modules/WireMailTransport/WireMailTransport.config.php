<?php

namespace ProcessWire;

/**
 * WireMailTransport module settings
 *
 * Credentials for every service can be saved side by side; "Active service" picks the one
 * that sends. Secrets (passwords, keys) are write-only: their fields are named with a leading
 * `_` so ProcessWire never stores or renders them, and handleSecrets() saves a new value only
 * when one is typed.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class WireMailTransportConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'service' => 'native',
			'smtpHost' => '',
			'smtpPort' => '',
			'smtpEncryption' => 'starttls',
			'smtpUser' => '',
			'smtpPassword' => '',
			'sesAccessKey' => '',
			'sesSecretKey' => '',
			'sesRegion' => 'eu-central-1',
			'resendApiKey' => '',
			'sendSingle' => 0,
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$modules = $this->wire()->modules;
		$sanitizer = $this->wire()->sanitizer;

		$this->handleSecrets();
		/** @var WireMailTransport $mailer */
		$mailer = $modules->get('WireMailTransport');
		$this->handleTest($mailer);

		// Active service + status
		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'service');
		$f->label = $this->_('Active service');
		$f->icon = 'paper-plane';
		$f->description = $this->_('The service that sends all email. Credentials for the others stay saved, so you can switch back and forth.');
		foreach (WireMailTransport::services() as $name => $label) $f->addOption($name, $label);
		$f->required = true;
		$status = '<code>' . $sanitizer->entities($mailer->maskedDsn()) . '</code>';
		try {
			$mailer->transport();
		} catch (\Throwable $e) {
			$status = '<span class="ui-state-error-text">' . $sanitizer->entities($e->getMessage()) . '</span>';
		}
		$active = $this->wire()->mail->new()->className();
		if ($active !== 'WireMailTransport') {
			$status .= '<br><span class="ui-state-error-text">' . $sanitizer->entities(sprintf(
				$this->_('$mail->new() uses %s, not this module. Uninstall the other WireMail module or set $config->wireMail(\'module\', \'WireMailTransport\').'),
				$active,
			)) . '</span>';
		}
		$f->appendMarkup = '<p class="detail">' . $this->_('In use:') . ' ' . $status . '</p>';
		$f->notes = $this->_('The settings travel with the database: a database copied to another server (e.g. the deploy seed) brings the active service and credentials with it. Check this page after copying a database.');
		$inputfields->add($f);

		// SMTP
		$fs = $this->serviceFieldset('smtp', $this->_('SMTP (custom server)'), 'server', $mailer);
		$fs->description = $this->_('Any SMTP server: your host\'s, Microsoft 365, Gmail/Google Workspace, Mailgun/Postmark/Brevo SMTP…');
		$f = $modules->get('InputfieldText');
		$f->attr('name', 'smtpHost');
		$f->label = $this->_('Host');
		$f->attr('placeholder', 'smtp.example.com');
		$f->columnWidth = 50;
		$fs->add($f);
		$f = $modules->get('InputfieldInteger');
		$f->attr('name', 'smtpPort');
		$f->label = $this->_('Port');
		$f->attr('placeholder', '587');
		$f->notes = $this->_('Empty: 587, or 465 with SSL/TLS');
		$f->columnWidth = 20;
		$fs->add($f);
		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'smtpEncryption');
		$f->label = $this->_('Encryption');
		$f->addOptions([
			'starttls' => $this->_('STARTTLS (port 587)'),
			'ssl' => $this->_('SSL/TLS (port 465)'),
			'none' => $this->_('None (local servers only)'),
		]);
		$f->required = true;
		$f->columnWidth = 30;
		$fs->add($f);
		$f = $modules->get('InputfieldText');
		$f->attr('name', 'smtpUser');
		$f->label = $this->_('User name');
		$f->attr('autocomplete', 'off');
		$f->notes = $this->_('Empty: no login');
		$f->columnWidth = 50;
		$fs->add($f);
		$fs->add($this->secretField('smtpPassword', $this->_('Password'), $mailer, 50));
		$inputfields->add($fs);

		// Amazon SES
		$fs = $this->serviceFieldset('ses', $this->_('Amazon SES'), 'amazon', $mailer);
		$fs->description = $this->_('Sends over the SES API (HTTPS). Use the keys of an IAM user allowed to ses:SendEmail and ses:SendRawEmail; the sender domain must be verified in SES and the account out of the sandbox.');
		$f = $modules->get('InputfieldText');
		$f->attr('name', 'sesAccessKey');
		$f->label = $this->_('Access key ID');
		$f->attr('autocomplete', 'off');
		$f->columnWidth = 35;
		$fs->add($f);
		$fs->add($this->secretField('sesSecretKey', $this->_('Secret access key'), $mailer, 35));
		$f = $modules->get('InputfieldText');
		$f->attr('name', 'sesRegion');
		$f->label = $this->_('Region');
		$f->attr('placeholder', 'eu-central-1');
		$f->columnWidth = 30;
		$fs->add($f);
		$inputfields->add($fs);

		// Resend
		$fs = $this->serviceFieldset('resend', $this->_('Resend'), 'envelope', $mailer);
		$fs->description = $this->_('Sends over the Resend API (HTTPS). The sender domain must be verified in Resend.');
		$fs->add($this->secretField('resendApiKey', $this->_('API key'), $mailer, 100));
		$inputfields->add($fs);

		// Options
		$f = $modules->get('InputfieldCheckbox');
		$f->attr('name', 'sendSingle');
		$f->label = $this->_('Send a separate email to each recipient');
		$f->description = $this->_('Off: one email to all To recipients, who see each other (like a normal mail client). On: one email per To recipient, like core WireMail; Cc and Bcc go with the first one only.');
		$f->collapsed = Inputfield::collapsedBlank;
		$inputfields->add($f);

		// Test
		$email = (string) $this->wire()->user->email;
		$f = $modules->get('InputfieldMarkup');
		$f->attr('name', '_test');
		$f->label = $this->_('Test');
		$f->icon = 'flask';
		if ($email === '') {
			$f->value = '<p class="detail">' . $this->_('Add an email address to your user account to send a test email.') . '</p>';
		} else {
			$b = $modules->get('InputfieldButton');
			$b->attr('name', '_send_test');
			$b->attr('value', sprintf($this->_('Send test email to %s'), $email));
			$b->icon = 'paper-plane-o';
			$b->href = $this->wire()->config->urls->admin . 'module/edit?name=WireMailTransport&sendTest=1&token='
				. rawurlencode($this->wire()->session->CSRF->getTokenValue('wiremail-test'));
			$b->setSecondary(true);
			$f->value = $b->render();
			$f->notes = $this->_('Uses the saved settings: save first. Errors are also written to the "wiremail" log (Setup → Logs).');
		}
		$inputfields->add($f);

		return $inputfields;
	}

	/**
	 * Fieldset for one service, open when it is the active one
	 *
	 */
	protected function serviceFieldset(string $service, string $label, string $icon, WireMailTransport $mailer): InputfieldFieldset {
		$fs = $this->wire()->modules->get('InputfieldFieldset');
		$fs->attr('name', "_service_$service");
		$isActive = ($mailer->service ?: 'native') === $service;
		$fs->label = $isActive ? sprintf($this->_('%s (active)'), $label) : $label;
		$fs->icon = $icon;
		$fs->collapsed = $isActive ? Inputfield::collapsedNo : Inputfield::collapsedYes;
		return $fs;
	}

	/**
	 * Write-only field for a secret: never rendered with its value
	 *
	 * Named `_{setting}` (ProcessWire doesn't store `_` fields); handleSecrets() saves it.
	 *
	 */
	protected function secretField(string $setting, string $label, WireMailTransport $mailer, int $width): InputfieldText {
		$isSet = (string) $mailer->get($setting) !== '';
		$f = $this->wire()->modules->get('InputfieldText');
		$f->attr('name', "_$setting");
		$f->attr('type', 'password');
		$f->attr('autocomplete', 'new-password');
		$f->attr('value', '');
		$f->label = $label;
		$f->columnWidth = $width;
		if ($isSet) {
			$f->attr('placeholder', '•••••••• ' . $this->_('(saved)'));
			$f->notes = $this->_('Saved. Leave empty to keep it, type a new one to replace it, or enter a single "-" to remove it.');
		} else {
			$f->notes = $this->_('Not set.');
		}
		return $f;
	}

	/**
	 * On save: store secrets that were typed ("-" removes one), keep the others
	 *
	 */
	protected function handleSecrets(): void {
		$input = $this->wire()->input;
		if (!$input->requestMethod('POST') || !$input->post('submit_save_module')) return;
		if (!$this->wire()->session->CSRF->hasValidToken()) return;
		$modules = $this->wire()->modules;
		foreach (WireMailTransport::secretSettings as $setting) {
			$value = $input->post("_$setting");
			if (!is_string($value) || $value === '') continue;
			$value = trim($value) === '-' ? '' : trim($value);
			$modules->saveConfig('WireMailTransport', $setting, $value);
		}
	}

	/**
	 * ?sendTest=1&token=…: send a test email to the current user
	 *
	 */
	protected function handleTest(WireMailTransport $mailer): void {
		$input = $this->wire()->input;
		if (!$input->get('sendTest')) return;
		if ((string) $input->get('token') !== $this->wire()->session->CSRF->getTokenValue('wiremail-test')) {
			$this->error($this->_('Test email not sent: the link expired, try again.'));
			return;
		}
		$to = (string) $this->wire()->user->email;
		if ($to === '') return;

		$host = $this->wire()->config->httpHost;
		$sent = $mailer->to($to)
			->subject(sprintf($this->_('Test email from %s'), $host))
			->bodyHTML('<p>' . $this->wire()->sanitizer->entities(sprintf(
				$this->_('This test email was sent by WireMailTransport on %1$s through %2$s.'),
				$host,
				WireMailTransport::services()[$mailer->service ?: 'native'] ?? $mailer->service,
			)) . '</p>')
			->send();
		if ($sent) {
			$this->message(sprintf($this->_('Test email sent to %s.'), $to));
		} else {
			$this->error(sprintf($this->_('Test email failed: %s'), implode('; ', $mailer->getErrors())));
		}
	}
}
