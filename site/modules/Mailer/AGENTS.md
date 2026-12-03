# Mailer

Utility module: composes emails from PHP/HTML templates (subject, shared layout, inlined CSS,
plain-text version, attachments) and sends them through `$mail` (WireMail). Other modules call
it for system emails, invoices, offers, invitations. It has no schema, endpoints, abilities or
hooks of its own, and does not follow the Blueprint structure.

**It does not deliver mail itself.** Delivery is whatever WireMail module is installed: core
`WireMail` (PHP `mail()`; in DDEV that goes to Mailpit) or, in production, `WireMailTransport`
(SMTP, Amazon SES or Resend, chosen in its settings). Don't add SMTP code to Mailer.

Full PHP API, template contract and settings: [API.md](API.md). Workflows (send, add a template,
attach, test, debug): the `processwire-mailer` skill (`.agents/skills/processwire-mailer/`).

## Structure

```
site/modules/Mailer/
├── Mailer.module.php     template(), email(), render(), send() + template helpers
├── MailerMessage.php     one email: to/cc/bcc/from/replyTo, attachFile/attachData/attachPdf, render(), send()
├── Mailer.config.php     sender, brand (name, logo, accent, footer), formats, redirectTo, log, previews
├── composer.json         tijsverkoyen/css-to-inline-styles, only for updating vendor/
├── vendor/               CSS inliner, committed to git
└── templates/
    ├── _layout.php       the shell around every email (header, card, footer, CSS)
    ├── default.php       generic message: title, text, button, note
    ├── invoice.php       cover email for an invoice (same data as the Pdf invoice)
    ├── offer.php         cover email for an offer (same data as the Pdf offer)
    ├── password-reset.php
    ├── user-invite.php
    └── {name}.sample.php sample data per template (settings preview, data shape reference)
```

## Usage

```php
$mailer = $modules->get('Mailer');   // not $mail: that is ProcessWire's WireMail API variable

$mailer->template('invoice', $data)
	->to($client->email, $client->title)
	->attachPdf('invoice', $data, "Invoice-{$data['number']}.pdf")
	->send();                                   // int: recipients accepted, 0 on failure

$mailer->template('default', ['subject' => 'Export ready', 'message' => "Hi,\n\nYour export…",
	'button' => ['url' => $url, 'label' => 'Download']])->to($user->email)->send();

$mailer->email()->to($email)->subject('Hi')->html('<p>Hello</p>')->send();     // no template
```

## Rules

- **Where templates go.** Same as Pdf: a module's own email templates live in that module
  (e.g. `site/modules/Invoices/mail/reminder.php`) and are passed by path. Site-specific
  templates and overrides of built-ins (including `_layout.php`) go in `site/mail/{name}.php`
  and are passed by name. Email templates are, with PDF templates, the only markup allowed in
  this headless site.
- **Data in, email out.** The calling module builds `$data` (queries, access, URLs, tokens);
  the template only formats it. Invoice and offer emails take the same `$data` as the Pdf
  templates, so one array builds the email and its attachment.
- **Every template gets a `{name}.sample.php`** returning sample data. Modules → Configure →
  Mailer previews it (HTML, Text) and sends it to the current user (Send test).
- **Template contract:** the file outputs the body HTML and sets `$subject` (required),
  optionally `$preheader`, `$layout` (name/path, or `false` for none) and `$text` (else
  generated from the HTML). It gets `$data`, each `$data` key as a variable (except the
  reserved `mailer data subject preheader layout text content brand`), `$mailer`, `$brand` and
  the API variables.
- **Translate with `labels`**, don't copy a template to change its wording.
- **Escape** every value with `$mailer->e()`, `lines()` or `paragraphs()`. Only `body` in
  `default` is raw HTML.
- **Email HTML is not web HTML.** Tables for layout, no flex/grid, no `var()`, no JS, no SVG
  images, absolute `https://` URLs for links and images. CSS goes in `_layout.php`'s `<style>`
  and is inlined on send; use `$mailer->button()` and `$mailer->summary()` instead of new markup.
- **Links point at Office or the PWA**, never at Core: Core has no HTML pages. The caller builds
  the URL (and any token).
- **Access control** is the caller's job: check that the user may send this (permission on the
  endpoint or ability) and may see what goes into `$data`.
- **Redirect on non-production:** `$config->Mailer = ['redirectTo' => 'dev@…'];` in
  `site/config.php` sends everything there (Cc/Bcc dropped, original recipients in the
  subject). Any setting can be overridden this way.
- **Recording sent emails** on a record (history, "sent on…") belongs to the feature module:
  hook after `Mailer::send` (a hook file) or store it after `send()` returns. The `mailer` log
  has one line per email, not the content.
- **Cc/Bcc:** passed to the transport's `cc()`/`bcc()` (WireMailTransport has them). Core
  WireMail has none: Mailer adds Cc/Bcc headers instead, and since core sends one message per
  To recipient, each Cc gets a copy per To. Use WireMailTransport when Cc matters.
- **Updating the inliner:** `ddev exec -d /var/www/html/site/modules/Mailer composer update --no-dev`,
  preview every template, commit `vendor/` and `composer.lock`.

## Checking a template

Preview in Modules → Configure → Mailer, or on the CLI:

```bash
cat <<'EOF' | ddev exec php index.php --at-stdin
$mailer = $modules->get('Mailer');
$p = $mailer->template('invoice', $mailer->sampleData('invoice'))->render();
echo $p['subject'], "\n\n", $p['text'];
EOF
```

Sent mail in DDEV lands in Mailpit (`ddev mailpit`); its HTML Check tab scores client support.
