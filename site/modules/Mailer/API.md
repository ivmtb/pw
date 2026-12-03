# Mailer API

```php
/** @var Mailer $mailer */
$mailer = $modules->get('Mailer');
```

Use `$mailer`, not `$mail`: `$mail` is ProcessWire's WireMail API variable, which Mailer sends
through.

## Mailer

| Method | Returns | Description |
|---|---|---|
| `template(string $template, array $data = [])` | `MailerMessage` | Start an email from a template: a name (`site/mail/{name}.php`, then `templates/{name}.php`) or a path to a `.php` file |
| `email()` | `MailerMessage` | Start an email without a template; set its content with `html()` and/or `text()` |
| `render(string $template, array $data = [])` | `array` | Render without sending: `subject`, `preheader`, `html` (full document, CSS inlined), `text` |
| `send(MailerMessage $message)` | `int` | Hookable. Sends through `$mail->new()`; called by `MailerMessage::send()` |
| `templates()` | `array` | Name => file of templates available by name (site and built-in; no `_partials`, no samples) |
| `templateFile(string $template)` | `string` | Resolve a name or path to a file; throws when missing |
| `sampleData(string $template)` | `array` | Data from `{name}.sample.php` next to the template |
| `partial(string $template, array $data = [])` | `string` | HTML of a partial (`_name`) for use inside templates |
| `finish(string $content, array $options)` | `array` | Layout + inline CSS + text version for body HTML (used internally, and for custom pipelines) |
| `inlineCss(string $html)` | `string` | Copy `<style>` rules into `style` attributes (the `<style>` stays) |
| `htmlToText(string $html)` | `string` | Hookable. Plain text from body HTML: links as `label (url)`, table rows as `label: value` |
| `renderTemplate(string $template, array $data = [], array $vars = [])` | `array` | Hookable. Run a template: `content`, `subject`, `preheader`, `layout`, `text` |

## MailerMessage

Every setter returns the message, so calls chain.

| Method | Description |
|---|---|
| `to($email, ?string $name = null)` | Add recipients: `'a@x.test'`, `'Ana <a@x.test>'`, `'a@x.test, b@x.test'`, `['a@x.test', …]` or `['a@x.test' => 'Ana']`. Invalid addresses throw |
| `cc(…)`, `bcc(…)` | Same arguments as `to()`. Need a transport with `cc()`/`bcc()` or core WireMail |
| `from(string $email, ?string $name = null)` | Sender, default: the From settings |
| `replyTo(string $email, ?string $name = null)` | Default: the Reply-To setting |
| `subject(string $subject)` | Overrides the template's `$subject` |
| `preheader(string $text)` | Inbox preview text; overrides the template's |
| `layout(string\|false\|null $layout)` | Layout name/path, `false` for none, `null` for the template's choice (default `_layout`) |
| `html(string $html)` | Body HTML without a template (wrapped in the layout) |
| `text(string $text)` | Plain-text version; alone (no html, no template) it makes a text-only email |
| `header(string $name, string $value)` | Extra header |
| `attachFile(string\|Pagefile $file, string $name = '')` | Attach a file path or a file/image field item |
| `attachData(string $bytes, string $name)` | Attach generated content (CSV, ICS…); a temp file is deleted after sending |
| `attachPdf(string $template, array $data, string $name, array $options = [])` | Render with the Pdf module and attach |
| `render()` | `subject`, `preheader`, `html`, `text` without sending (throws without content or subject) |
| `send()` | `int`: recipients the transport accepted, 0 on failure (logged) |
| `getRecipients('to'\|'cc'\|'bcc')`, `getTemplate()`, `getData()`, `getFrom()`, `getReplyTo()`, `getHeaders()`, `attachmentFiles()` | For hooks on `Mailer::send` |

```php
// Invoice with its PDF, a contract from a file field, a copy to accounting
$mailer->template('invoice', $data)
	->to($client->email, $client->title)
	->cc('accounting@client.test')
	->attachPdf('invoice', $data, "Invoice-{$data['number']}.pdf")
	->attachFile($invoice->contract)
	->send();

// Module's own template, by path, translated
$mailer->template(__DIR__ . '/mail/reminder.php', $data + ['labels' => ['subject' => 'Podsetnik: faktura %s']])
	->to($email)->send();

// Text only
$mailer->email()->to($admin)->subject('Import finished')->text("1.204 rows imported.\n3 skipped.")->send();
```

## Templates

A template is a PHP file. It **outputs the body HTML** (what goes inside the layout's card) and
**sets variables**:

| Variable | |
|---|---|
| `$subject` | Required (unless the caller sets `->subject()`) |
| `$preheader` | Inbox preview text (optional) |
| `$layout` | Layout name/path, or `false` to output a whole HTML document yourself (optional) |
| `$text` | Plain-text version (optional; generated from the HTML otherwise) |

It receives `$data`, each `$data` key as a variable (except the reserved names `mailer`, `data`,
`subject`, `preheader`, `layout`, `text`, `content`, `brand`: read those from `$data`), `$mailer`,
`$brand` (`name`, `url`, `logo`, `accent`, `footer` from the settings) and the ProcessWire API
variables.

```php
<?php namespace ProcessWire;
/**
 * Data: number, dueDate, buyer[contact], url, labels
 * @var Mailer $mailer
 * @var array $data
 */
$labels = ($data['labels'] ?? []) + ['subject' => 'Reminder: invoice %s', 'button' => 'View invoice'];
$subject = sprintf($labels['subject'], $data['number']);
$preheader = 'Due ' . $mailer->date($data['dueDate']);
?>
<h1><?= $mailer->e($subject) ?></h1>
<p>…</p>
<?= $mailer->button($data['url'], $labels['button']) ?>
```

The layout (`_layout.php`) gets `$content`, `$subject`, `$preheader`, `$brand`, `$data`. Marking
an element `data-text="off"` leaves it out of the generated text version (the "if the button
doesn't work" link, for example).

### Built-in templates

| Name | Data |
|---|---|
| `default` | `subject`, `title`, `message` (plain text, blank line = new paragraph) or `body` (HTML, not escaped), `button` (`url`, `label`), `note`, `signature`, `preheader` |
| `invoice` | Pdf invoice data (`number`, `date`, `dueDate`, `currency`, `seller`, `buyer`, `totals`/`items`, `payment`) + `message`, `url`, `labels`. Greets `buyer.contact`, signs `seller.contact` + `seller.name` |
| `offer` | Pdf offer data (`number`, `date`, `validUntil`, `title`, `currency`, `seller`, `buyer`, `totals`/`items`) + `message`, `url`, `labels` |
| `password-reset` | `name`, `url`, `expires` (text, e.g. `'60 minutes'`), `labels` |
| `user-invite` | `name`, `url`, `invitedBy`, `app`, `role`, `expires`, `message`, `labels` |

All of them accept `lang` (for `<html lang>`). See each file's docblock and `{name}.sample.php`.

### Helpers

| Method | |
|---|---|
| `e($value)` | HTML-escape |
| `lines($value)` | Escape and keep line breaks |
| `paragraphs($value)` | Escape plain text; blank lines start new `<p>` |
| `button(string $url, string $label)` | Accent-colored button (table markup, works in Outlook) |
| `summary(array $rows, ?string $strong = null)` | Label/value box; empty values skipped; `$strong` = label of the emphasized row |
| `number($v, int $decimals = 2)`, `money($v, string $currency = '')`, `date($v, ?string $format = null)` | Formatted with the settings |
| `documentTotal(array $data)` | `totals.total`, else computed from `items` with the Pdf module, else null |
| `brand()` | `name`, `url`, `logo`, `accent`, `footer` |

## Settings

Modules → Configure → Mailer. Each can be overridden per environment in `site/config.php`:
`$config->Mailer = ['redirectTo' => 'dev@example.com', 'fromEmail' => '…'];`

| Key | Default | |
|---|---|---|
| `fromEmail`, `fromName` | `''` | Sender (empty: `$config->wireMail('from')` or the transport's default) |
| `replyTo` | `''` | Default Reply-To |
| `brandName` | `''` | Header and sign-off name (empty: From name, then host) |
| `brandUrl` | `''` | Link of the header name/logo |
| `logo` | `''` | Absolute URL of a PNG/JPG, shown 32 px high |
| `accentColor` | `#18181b` | Buttons and links |
| `footer` | `''` | Plain text under every email (address, registration numbers) |
| `dateFormat`, `decimalPoint`, `thousandsSep` | `d.m.Y`, `,`, `.` | Formats for the helpers |
| `redirectTo` | `''` | Send every email here instead (Cc/Bcc dropped, original recipients in the subject and `X-Mailer-Original-To`) |
| `log` | `1` | One line per email in the `mailer` log |

## Hooks

- `Mailer::send` (after): `$event->arguments(0)` is the `MailerMessage`, `$event->return` the
  count. Record the email on a record, notify, collect metrics.
- `Mailer::renderTemplate` (after): change every template's output, e.g. add a line to `content`.
- `Mailer::htmlToText` (after): adjust text versions.

Use hook files (`processwire-autoload-hooks`), e.g. `site/modules/Invoices/hooks/invoice-sent.php`.
