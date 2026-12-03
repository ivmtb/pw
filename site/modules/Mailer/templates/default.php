<?php

namespace ProcessWire;

/**
 * Mailer template: default
 *
 * A generic message in the layout: heading, text, optional button and note. For system
 * notifications that don't need their own template.
 *
 * Data:
 *   subject    string  email subject (required)
 *   title      string  heading (optional)
 *   message    string  plain text, blank lines start new paragraphs (escaped)
 *   body       string  HTML instead of message (not escaped: build it from trusted values)
 *   button     array   url, label (optional)
 *   note       string  small text under the button, e.g. "If you didn't ask for this…" (optional)
 *   signature  string  sign-off, e.g. "Ana from Acme" (optional; default: brand name)
 *   preheader  string  inbox preview text (optional)
 *
 * @var Mailer $mailer
 * @var array $data
 * @var array $brand
 */

$subject = (string) ($data['subject'] ?? '');
$preheader = (string) ($data['preheader'] ?? '');
$button = $data['button'] ?? [];
$signature = (string) ($data['signature'] ?? $brand['name']);
?>
<?php if (!empty($data['title'])): ?>
<h1><?= $mailer->e($data['title']) ?></h1>
<?php endif ?>
<?= isset($data['body']) ? $data['body'] : $mailer->paragraphs($data['message'] ?? '') ?>
<?php if (!empty($button['url'])): ?>
<?= $mailer->button($button['url'], $button['label'] ?? $button['url']) ?>
<?php endif ?>
<?php if (!empty($data['note'])): ?>
<p class="muted"><?= $mailer->lines($data['note']) ?></p>
<?php endif ?>
<?php if ($signature !== ''): ?>
<p><?= $mailer->lines($signature) ?></p>
<?php endif ?>
