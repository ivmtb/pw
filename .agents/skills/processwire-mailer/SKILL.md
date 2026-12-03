---
name: processwire-mailer
description: Workflows for the Mailer module (site/modules/Mailer) that composes emails from PHP/HTML templates (shared layout, inlined CSS, text version, attachments) and sends them through the installed WireMail module. Use when a feature needs to send an email (system notification, invoice or offer with its PDF, password reset, user invitation, report), when adding or changing an email template (a module's own, a site template in site/mail/, an override of a built-in or of the layout), translating email wording, attaching files or generated PDFs/CSVs, setting the sender, brand, logo or footer, sending from an ApiRouter endpoint or ability, testing email in DDEV (Mailpit) or on staging (redirectTo), recording sent emails on a record, choosing or configuring SMTP delivery, or debugging an email that isn't sent, lands in spam, looks wrong in a client or has wrong characters.
---

# Email (Mailer module)

## Source of truth

- `site/modules/Mailer/API.md`: every method, the template contract, settings, hooks.
- `site/modules/Mailer/AGENTS.md`: structure and rules.
- `site/modules/Mailer/templates/`: `_layout.php`, the built-in templates and a
  `{name}.sample.php` per template (the data shape, by example).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **Mailer composes, WireMail delivers.** Mailer sends through `$mail->new()`. SMTP or a
  provider is the `WireMailTransport` module (service chosen in its settings, `processwire-wiremail` skill); never put SMTP code in Mailer or a feature.
- **`$mailer`, not `$mail`:** `$mail` is ProcessWire's WireMail API variable.
- **Data in, email out.** The calling module builds `$data` (queries, access, URLs, tokens); the
  template formats it. Invoice/offer emails take the **same `$data` as the Pdf templates**.
- **Where templates live:** a module's own in that module (`site/modules/Invoices/mail/`), passed
  **by path**; site-specific ones and overrides of built-ins (also `_layout.php`) in
  `site/mail/{name}.php`, passed **by name**. Never edit the built-ins for one project.
- **Every template has a `{name}.sample.php`.**
- **Escape everything** (`$mailer->e()`, `lines()`, `paragraphs()`); only `default`'s `body` is raw.
- **Translate with `labels`**, don't copy a template to change its wording.
- **Links go to Office or the PWA** (absolute `https://` URLs), never to Core.
- **Access control is the caller's:** permission on the endpoint/ability, `$page->viewable()` for
  what goes into `$data`. Don't let a client pick arbitrary recipients without a reason to.
- Email templates and PDF templates are the only markup allowed in this headless site.

## 1. Send an email from a module

```php
/** @var Mailer $mailer */
$mailer = $this->wire()->modules->get('Mailer');
$data = $this->invoiceData($invoice);          // the same array the Pdf invoice uses

$sent = $mailer->template('invoice', $data)
	->to($invoice->client->email, $invoice->client->title)
	->attachPdf('invoice', $data, "Invoice-{$data['number']}.pdf")
	->send();
if (!$sent) throw new WireException('The invoice email could not be sent');
```

| Want | Use |
|---|---|
| A notification without its own template | `template('default', ['subject' => …, 'title' => …, 'message' => "…\n\n…", 'button' => ['url' => …, 'label' => …]])` |
| Password reset / invitation | `password-reset` / `user-invite` with a URL to the Office/PWA page that takes the token |
| A personal note typed by the user (Office "send" dialog) | `$data['message']` (plain text, escaped) |
| Attach a file field item | `->attachFile($page->contract)` |
| Attach generated content | `->attachData($csv, 'export.csv')` |
| Copy to someone | `->cc()` / `->bcc()` |
| Answer to a person, not no-reply | `->replyTo($user->email, $user->title)` |
| Check what would be sent | `->render()` → `subject`, `preheader`, `html`, `text` |

`send()` returns the number of recipients accepted (0 = failed, see the `mailer` and `errors`
logs). Sending takes as long as the transport (SMTP: up to a few seconds); send once per
user action, not in loops over hundreds of records inside a request.

## 2. Send from an endpoint (Office "Send invoice" button)

`site/modules/Invoices/api/[id]/send.post.php` → `POST /api/invoices/{id}/send/`:

```php
<?php

namespace ProcessWire;

/**
 * Email an invoice with its PDF to the client
 *
 * Body: to (optional, default: client email), message (optional personal note).
 */

$invoice = $pages->get((int) $params['id']);
if (!$invoice->id || $invoice->template->name !== Invoices::template_invoice || !$invoice->editable()) {
	throw new Wire404Exception('Invoice not found');
}
$input = $modules->get('Validation')->validate($body, [
	'to' => 'nullable|email',
	'message' => 'nullable|string|max:2000',
]);

$data = $apiModule->invoiceData($invoice) + ['message' => $input['message'] ?? ''];
$sent = $modules->get('Mailer')->template('invoice', $data)
	->to($input['to'] ?? $invoice->client->email)
	->replyTo($user->email, $user->title)
	->attachPdf('invoice', $data, "Invoice-{$data['number']}.pdf")
	->send();
if (!$sent) throw new WireException('Sending failed', 502);

return ['sent' => true];
```

Document it in the module's `api/_openapi.php`; protect it with a permission (`processwire-auth`).
For an action AI clients should run too, make it an ability instead (`processwire-abilities`).

## 3. Add or change a template

1. **Pick the place:** module folder (by path) or `site/mail/{name}.php` (by name). To change a
   built-in or the layout for this site, copy it to `site/mail/` with the same name.
2. **Start from the closest built-in** (`default` for notifications, `invoice` for documents).
   Keep the docblock listing every data key and the `$labels` array.
3. **Set `$subject`** (and `$preheader`), output the body HTML. Use `<h1>`, `<p>`, `<p class="muted">`,
   `$mailer->button()`, `$mailer->summary()`; add CSS to `_layout.php` (copied to `site/mail/`),
   not inline in templates.
4. **Write `{name}.sample.php`** with realistic data: long names, diacritics (č ć đ š ž).
5. **Preview** (see 5); check HTML and Text.
6. **Document** it in the module's `AGENTS.md`: name, path, what builds its data.

Email HTML rules (clients are not browsers):

| Do | Don't |
|---|---|
| Tables for columns, `role="presentation"` | flexbox, grid, floats, `position` |
| CSS in the layout's `<style>` (inlined on send) | `var()`, external stylesheets, web fonts you rely on |
| `$mailer->button()` for calls to action | `<button>`, JS, forms |
| Absolute `https://` URLs; PNG/JPG images with `alt` | SVG images, relative URLs, `data:` images |
| Key facts in text (amount, due date) | Important information only in an image |
| `data-text="off"` on HTML-only bits | Hand-writing a `$text` unless the generated one is wrong |

## 4. Configure sending

| Want | How |
|---|---|
| Sender, Reply-To, brand, logo, footer | Modules → Configure → Mailer |
| Real delivery (production) | `WireMailTransport` installed, service and credentials in Modules → Configure → WireMail Transport (`processwire-wiremail` skill); Mailer uses it automatically. Set up SPF/DKIM for the From domain |
| Development | Nothing: DDEV routes `mail()` to Mailpit (`ddev mailpit`) |
| Staging: nobody real gets mail | `$config->Mailer = ['redirectTo' => 'team@…'];` in `site/config.php` |
| Other setting per environment | Same `$config->Mailer` array, any setting key |
| Record "sent on…" on the invoice | Hook file after `Mailer::send` in the feature module, or save after `send()` returns |

## 5. Preview and test

- **Settings:** Modules → Configure → Mailer → Templates: **HTML**, **Text** and **Send test** (to
  your user's email) per template, with `{name}.sample.php`. Templates passed by path aren't listed.
- **CLI:**

```bash
cat <<'EOF' | ddev exec php index.php --at-stdin
$mailer = $modules->get('Mailer');
$t = 'invoice'; // or a path
$m = $mailer->template($t, $mailer->sampleData($t));
$p = $m->render();
echo $p['subject'], "\n", $p['preheader'], "\n\n", $p['text'];
$m->to('test@example.test')->send();   // → Mailpit
EOF
```

- **Mailpit** (`ddev mailpit`, API `http://127.0.0.1:8025/api/v1/` inside the web container):
  check headers, attachments, the **HTML Check** score and **Link Check**. Clear it with
  `ddev exec 'curl -s -X DELETE http://127.0.0.1:8025/api/v1/messages'`.

## 6. Debug

| Symptom | Check |
|---|---|
| `send()` returns 0 | `mailer`, `wiremail` and `errors` logs; Modules → Configure → WireMail Transport (active service, Send test); a blacklisted address (`$config->wireMail('blacklist')`) |
| `Mailer: template not found` | Name → `site/mail/` then `templates/`; path → must exist. `$mailer->templates()` lists names |
| `the message has no subject` | The template didn't set `$subject` and no `->subject()` |
| A `$data` key is not a variable in the template | Reserved name (`subject`, `text`, `layout`…): read `$data['…']` |
| Lands in spam | `mail()` in production: install SMTP. From address not on an SPF/DKIM-authorized domain |
| Looks wrong in Outlook/Gmail | Flex/grid/`var()`/SVG used, or CSS outside `_layout.php`; check Mailpit's HTML Check |
| Logo missing | Not an absolute https URL, or SVG |
| `does not support cc` | The transport has no `cc()`/`bcc()`: use WireMailTransport |
| Cc person gets duplicates | Core WireMail (one message per To): use WireMailTransport |
| Real people got staging mail | `redirectTo` missing in that environment's `$config->Mailer` |
| `CSS inliner is missing from vendor/` | `site/modules/Mailer/vendor/` not deployed: it is committed, check `.gitignore` |
