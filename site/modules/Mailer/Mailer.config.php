<?php

namespace ProcessWire;

/**
 * Mailer module settings
 *
 * Any setting can be overridden per environment in site/config.php:
 * `$config->Mailer = ['redirectTo' => 'dev@example.com'];`
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class MailerConfig extends ModuleConfig {

	public function getDefaults(): array {
		return [
			'fromEmail' => '',
			'fromName' => '',
			'replyTo' => '',
			'brandName' => '',
			'brandUrl' => '',
			'logo' => '',
			'accentColor' => '#18181b',
			'footer' => '',
			'dateFormat' => 'd.m.Y',
			'decimalPoint' => ',',
			'thousandsSep' => '.',
			'redirectTo' => '',
			'log' => 1,
		];
	}

	public function getInputfields(): InputfieldWrapper {
		$inputfields = parent::getInputfields();
		$modules = $this->wire()->modules;
		$config = $this->wire()->config;

		/** @var Mailer $mailer */
		$mailer = $modules->get('Mailer');
		$this->handlePreview($mailer);

		$overrides = $config->get('Mailer');
		if (is_array($overrides) && count($overrides)) {
			$this->warning(sprintf(
				$this->_('$config->Mailer in site/config.php overrides these settings: %s'),
				implode(', ', array_keys($overrides)),
			));
		}

		// Sender
		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->label = $this->_('Sender');
		$fieldset->icon = 'paper-plane-o';
		$fieldset->description = sprintf(
			$this->_('Mail is delivered by the installed WireMail module: %s. Install WireMailTransport and choose SMTP, Amazon SES or Resend in its settings for production.'),
			$this->wire()->mail->new()->className(),
		);

		$f = $modules->get('InputfieldEmail');
		$f->attr('name', 'fromEmail');
		$f->label = $this->_('From address');
		$f->description = $this->_('Must be allowed by your mail server or provider (SPF/DKIM), usually an address on your own domain.');
		$f->columnWidth = 34;
		$fieldset->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'fromName');
		$f->label = $this->_('From name');
		$f->columnWidth = 33;
		$fieldset->add($f);

		$f = $modules->get('InputfieldEmail');
		$f->attr('name', 'replyTo');
		$f->label = $this->_('Reply-To address');
		$f->description = $this->_('Where replies go, e.g. office@ instead of a no-reply sender.');
		$f->columnWidth = 33;
		$fieldset->add($f);

		$inputfields->add($fieldset);

		// Brand
		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->label = $this->_('Brand');
		$fieldset->icon = 'paint-brush';
		$fieldset->description = $this->_('Used by the layout (_layout.php) of every email.');

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'brandName');
		$f->label = $this->_('Name');
		$f->description = $this->_('Company or app name in the header and sign-off. Default: the From name.');
		$f->columnWidth = 50;
		$fieldset->add($f);

		$f = $modules->get('InputfieldURL');
		$f->attr('name', 'brandUrl');
		$f->label = $this->_('Link');
		$f->description = $this->_('Where the header name/logo links to, e.g. the Office or PWA URL.');
		$f->columnWidth = 50;
		$fieldset->add($f);

		$f = $modules->get('InputfieldURL');
		$f->attr('name', 'logo');
		$f->label = $this->_('Logo URL');
		$f->description = $this->_('Absolute https URL of a PNG or JPG (no SVG: Gmail and Outlook don\'t show it), about 2× the displayed size. Shown 32 px high. Empty: the name as text.');
		$f->columnWidth = 50;
		$fieldset->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'accentColor');
		$f->attr('pattern', '^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$');
		$f->label = $this->_('Accent color');
		$f->description = $this->_('Hex color of buttons, e.g. #18181b. Pick one with white text readable on it.');
		$f->columnWidth = 50;
		$fieldset->add($f);

		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', 'footer');
		$f->label = $this->_('Footer');
		$f->description = $this->_('Plain text under every email: company name, address, registration numbers. Line breaks are kept.');
		$f->rows = 3;
		$fieldset->add($f);

		$inputfields->add($fieldset);

		// Formats
		$f = $modules->get('InputfieldText');
		$f->attr('name', 'dateFormat');
		$f->label = $this->_('Date format');
		$f->description = $this->_('PHP date() format used by $mailer->date(), e.g. d.m.Y or Y-m-d.');
		$f->columnWidth = 34;
		$inputfields->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'decimalPoint');
		$f->label = $this->_('Decimal point');
		$f->columnWidth = 33;
		$inputfields->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'thousandsSep');
		$f->label = $this->_('Thousands separator');
		$f->columnWidth = 33;
		$inputfields->add($f);

		// Delivery
		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->label = $this->_('Testing and logging');
		$fieldset->icon = 'flask';

		$f = $modules->get('InputfieldEmail');
		$f->attr('name', 'redirectTo');
		$f->label = $this->_('Redirect all email to');
		$f->description = $this->_('Every email goes to this address instead of its recipients (Cc/Bcc dropped); the subject starts with the original recipients. For staging and test servers. Better set per environment in site/config.php: $config->Mailer = [\'redirectTo\' => \'…\'];');
		$f->columnWidth = 50;
		$fieldset->add($f);

		$f = $modules->get('InputfieldCheckbox');
		$f->attr('name', 'log');
		$f->label = $this->_('Log sent email');
		$f->description = $this->_('One line per email in the "mailer" log (Setup → Logs): template, recipients, subject, result. Not the content.');
		$f->columnWidth = 50;
		$fieldset->add($f);

		$inputfields->add($fieldset);

		$inputfields->add($this->templatesFieldset($mailer));

		return $inputfields;
	}

	/**
	 * ?preview={name}&as=html|text: show the template rendered with its sample data and exit.
	 * ?sendTest={name}&token=…: send it to the current user's email address.
	 *
	 * The settings page is only open to users who may configure modules.
	 *
	 */
	protected function handlePreview(Mailer $mailer): void {
		$input = $this->wire()->input;
		$name = (string) ($input->get('preview') ?? $input->get('sendTest') ?? '');
		if ($name === '') return;
		if (!array_key_exists($name, $mailer->templates())) {
			$this->error(sprintf($this->_('Unknown email template: %s'), $name));
			return;
		}

		try {
			$message = $mailer->template($name, $mailer->sampleData($name));

			if ($input->get('sendTest') !== null) {
				$session = $this->wire()->session;
				if ((string) $input->get('token') !== $session->CSRF->getTokenValue('mailer-test')) {
					$this->error($this->_('Test email not sent: the link expired, try again.'));
					return;
				}
				$to = (string) $this->wire()->user->email;
				if ($to === '') {
					$this->error($this->_('Your user account has no email address.'));
					return;
				}
				$sent = $message->to($to)->send();
				if ($sent) {
					$this->message(sprintf($this->_('Test email “%1$s” sent to %2$s.'), $name, $to));
				} else {
					$this->error(sprintf($this->_('Test email “%s” could not be sent. See the mailer and errors logs.'), $name));
				}
				return;
			}

			$parts = $message->render();
			while (ob_get_level() > 0) ob_end_clean();
			if ($input->get('as') === 'text') {
				header('Content-Type: text/plain; charset=utf-8');
				echo 'Subject: ' . $parts['subject'] . "\n";
				if ($parts['preheader'] !== '') echo 'Preheader: ' . $parts['preheader'] . "\n";
				echo "\n" . $parts['text'];
			} else {
				header('Content-Type: text/html; charset=utf-8');
				echo $parts['html'];
			}
			exit;
		} catch (\Throwable $e) {
			$this->error(sprintf($this->_('Email “%1$s” failed: %2$s'), $name, $e->getMessage()));
		}
	}

	/**
	 * Table of available templates with preview and test buttons
	 *
	 */
	protected function templatesFieldset(Mailer $mailer): InputfieldFieldset {
		$modules = $this->wire()->modules;
		$config = $this->wire()->config;
		$sanitizer = $this->wire()->sanitizer;
		$url = $config->urls->admin . 'module/edit?name=Mailer';
		$token = $this->wire()->session->CSRF->getTokenValue('mailer-test');
		$email = (string) $this->wire()->user->email;

		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->attr('name', '_templates');
		$fieldset->label = $this->_('Templates');
		$fieldset->icon = 'envelope-o';
		$fieldset->description = $this->_('HTML and Text open the template rendered with the data in its {name}.sample.php file, in a new tab. Send test emails it to you. Templates by name come from site/mail/ (site) and this module\'s templates/ (built-in); a site template overrides a built-in one with the same name. Save the settings first to see changes in previews.');

		/** @var MarkupAdminDataTable $table */
		$table = $modules->get('MarkupAdminDataTable');
		$table->setEncodeEntities(false);
		$table->setSortable(false);
		$table->headerRow([$this->_('Name'), $this->_('Source'), $this->_('Sample data'), '']);

		$sitePath = $config->paths->site . 'mail/';
		foreach ($mailer->templates() as $name => $file) {
			$isSite = str_starts_with($file, $sitePath);
			$hasSample = is_file(preg_replace('/\.php$/', '.sample.php', $file));
			$buttons = '';
			$actions = [
				'html' => ['HTML', 'eye', '&preview=' . rawurlencode($name) . '&as=html', '_blank', false],
				'text' => [$this->_('Text'), 'file-text-o', '&preview=' . rawurlencode($name) . '&as=text', '_blank', true],
			];
			if ($email !== '') {
				$actions['send'] = [$this->_('Send test'), 'paper-plane-o', '&sendTest=' . rawurlencode($name) . '&token=' . rawurlencode($token), '', true];
			}
			foreach ($actions as $as => [$label, $icon, $query, $target, $secondary]) {
				$b = $modules->get('InputfieldButton');
				$b->attr('name', "_preview_{$name}_$as");
				$b->attr('value', $label);
				$b->icon = $icon;
				$b->href = $url . $query;
				if ($target !== '') $b->target = $target;
				$b->setSmall(true);
				$b->setSecondary($secondary);
				$buttons .= $b->render() . ' ';
			}
			$table->row([
				'<strong>' . $sanitizer->entities($name) . '</strong>',
				$isSite ? $this->_('Site') . ' <span class="detail">site/mail/</span>' : $this->_('Built-in'),
				$hasSample ? $this->_('Yes') : '<span class="detail">' . $this->_('No (renders with empty data)') . '</span>',
				$buttons,
			]);
		}

		$f = $modules->get('InputfieldMarkup');
		$f->attr('name', '_templates_table');
		$f->label = $this->_('Available templates');
		$f->skipLabel = Inputfield::skipLabelHeader;
		$f->value = $table->render();
		if ($email === '') $f->notes = $this->_('Add an email address to your user account to send test emails.');
		$fieldset->add($f);

		return $fieldset;
	}
}
