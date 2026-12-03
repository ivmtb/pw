<?php

namespace ProcessWire;

/**
 * Mailer template: user-invite
 *
 * Invitation to a new user account. The caller creates the user and an activation link
 * (Office or PWA page where they set their password).
 *
 * Data:
 *   name       string  invited user's name (optional)
 *   url        string  activation link (required)
 *   invitedBy  string  name of the person who invited them (optional)
 *   app        string  what they are invited to, e.g. 'Acme Office' (optional; default: brand name)
 *   role       string  role shown in the email, e.g. 'Sales' (optional)
 *   expires    string  how long the link works, as text, e.g. '7 days' (optional)
 *   message    string  personal note from the inviter, plain text (optional)
 *   labels     array   overrides for any label below
 *
 * @var Mailer $mailer
 * @var array $data
 * @var array $brand
 */

$labels = ($data['labels'] ?? []) + [
	'subject' => 'You\'re invited to %s',
	'subjectBy' => '%1$s invited you to %2$s',
	'greeting' => 'Hi %s,',
	'greetingNoName' => 'Hi,',
	'intro' => 'An account has been created for you in %s.',
	'introBy' => '%1$s created an account for you in %2$s.',
	'role' => 'Your role: %s.',
	'action' => 'Set your password to start using it:',
	'button' => 'Accept invitation',
	'expires' => 'The link works for %s.',
	'fallback' => 'If the button doesn\'t work, open this link:',
];
$name = trim((string) ($data['name'] ?? ''));
$by = trim((string) ($data['invitedBy'] ?? ''));
$app = (string) (($data['app'] ?? '') ?: $brand['name']);
$url = (string) ($data['url'] ?? '');

$subject = $by !== '' ? sprintf($labels['subjectBy'], $by, $app) : sprintf($labels['subject'], $app);
$preheader = $by !== '' ? sprintf($labels['introBy'], $by, $app) : sprintf($labels['intro'], $app);
?>
<h1><?= $mailer->e($subject) ?></h1>
<p><?= $mailer->e($name !== '' ? sprintf($labels['greeting'], $name) : $labels['greetingNoName']) ?></p>
<p><?= $mailer->e($preheader) ?><?php if (!empty($data['role'])): ?> <?= $mailer->e(sprintf($labels['role'], $data['role'])) ?><?php endif ?></p>
<?php if (!empty($data['message'])): ?>
<?= $mailer->paragraphs($data['message']) ?>
<?php endif ?>
<p><?= $mailer->e($labels['action']) ?></p>
<?= $mailer->button($url, $labels['button']) ?>
<?php if (!empty($data['expires'])): ?>
<p class="muted"><?= $mailer->e(sprintf($labels['expires'], $data['expires'])) ?></p>
<?php endif ?>
<p class="muted" data-text="off"><?= $mailer->e($labels['fallback']) ?><br><a href="<?= $mailer->e($url) ?>"><?= $mailer->e($url) ?></a></p>
