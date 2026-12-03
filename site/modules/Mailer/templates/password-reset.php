<?php

namespace ProcessWire;

/**
 * Mailer template: password-reset
 *
 * Link to set a new password. The caller creates the token and the URL (Office or PWA page
 * that accepts it) and says how long it is valid.
 *
 * Data:
 *   name     string  user's name (optional)
 *   url      string  reset link (required)
 *   expires  string  how long the link works, as text, e.g. '60 minutes' (optional)
 *   labels   array   overrides for any label below
 *
 * @var Mailer $mailer
 * @var array $data
 * @var array $brand
 */

$labels = ($data['labels'] ?? []) + [
	'subject' => 'Reset your %s password',
	'title' => 'Reset your password',
	'greeting' => 'Hi %s,',
	'greetingNoName' => 'Hi,',
	'intro' => 'We received a request to reset the password of your %s account. Choose a new one with the button below.',
	'button' => 'Set a new password',
	'expires' => 'The link works for %s and can be used once.',
	'ignore' => 'If you didn\'t ask for this, ignore this email: your password stays the same.',
	'fallback' => 'If the button doesn\'t work, open this link:',
];
$name = trim((string) ($data['name'] ?? ''));
$url = (string) ($data['url'] ?? '');

$subject = sprintf($labels['subject'], $brand['name']);
$preheader = $labels['ignore'];
?>
<h1><?= $mailer->e($labels['title']) ?></h1>
<p><?= $mailer->e($name !== '' ? sprintf($labels['greeting'], $name) : $labels['greetingNoName']) ?></p>
<p><?= $mailer->e(sprintf($labels['intro'], $brand['name'])) ?></p>
<?= $mailer->button($url, $labels['button']) ?>
<?php if (!empty($data['expires'])): ?>
<p><?= $mailer->e(sprintf($labels['expires'], $data['expires'])) ?></p>
<?php endif ?>
<p class="muted"><?= $mailer->e($labels['ignore']) ?></p>
<p class="muted" data-text="off"><?= $mailer->e($labels['fallback']) ?><br><a href="<?= $mailer->e($url) ?>"><?= $mailer->e($url) ?></a></p>
