# WireMailTransport API

Use it through ProcessWire's mail API: `$mail->new()`, `wireMail()` or the Mailer module.
When WireMailTransport is installed they return a `WireMailTransport` instance, so every
[WireMail method](../../../wire/core/WireMail/API.md) works, plus the ones below.

```php
$m = wireMail();   // WireMailTransport when installed
$sent = $m->to('Ana Anić <ana@client.test>')
	->cc('accounting@client.test')
	->bcc('archive@acme.test')
	->from('office@acme.test', 'Acme Studio')
	->subject('Invoice INV-42')
	->bodyHTML($html)                 // text version generated unless body() is set
	->attachment($file, 'Invoice INV-42.pdf')
	->send();
if (!$sent) $log->error(implode('; ', $m->getErrors()));
```

## Methods

| Method | Returns | Description |
|---|---|---|
| `cc($email = null, $name = null)` | `$this` | Add Cc recipients: same formats as `to()` (`'a@x'`, `'Name <a@x>'`, CSV, list, `[email => name]`); `null` clears |
| `bcc($email = null, $name = null)` | `$this` | Add Bcc recipients, as `cc()` |
| `getCopies('cc'\|'bcc')` | `array` | email => name |
| `send()` | `int` | Hookable. Number of To recipients sent to, 0 on failure. Never throws |
| `getErrors()` | `string[]` | Errors of the last `send()` (also in the `wiremail` log) |
| `WireMailTransport::services()` | `array` | Service name => label |
| `dsn(?string $service = null)` | `string` | Symfony Mailer DSN built from the settings (contains secrets: don't output it); throws when a required setting is missing |
| `maskedDsn(?string $dsn = null)` | `string` | DSN with passwords and keys hidden (or the missing-setting message) |
| `transport()` | `TransportInterface` | The Symfony Mailer transport (created once per request); throws on a missing/invalid setting |

## Settings

Module settings (Modules → Configure → WireMail Transport):

| Key | Default | |
|---|---|---|
| `service` | `native` | `native`, `smtp`, `ses`, `resend`, `null` |
| `smtpHost`, `smtpPort`, `smtpEncryption`, `smtpUser`, `smtpPassword` | `''`, `''` (587/465), `starttls` | SMTP |
| `sesAccessKey`, `sesSecretKey`, `sesRegion` | `''`, `''`, `eu-central-1` | Amazon SES |
| `resendApiKey` | `''` | Resend |
| `sendSingle` | `0` | One message per To recipient; Cc/Bcc with the first |

`smtpPassword`, `sesSecretKey` and `resendApiKey` are write-only in the admin. In code (a
migration script for a fresh environment, for example) set them with
`$modules->saveConfig('WireMailTransport', ['service' => 'smtp', 'smtpHost' => …])`, never with
literal secrets in committed files.

Core settings that still apply, in `site/config.php`: `$config->wireMail('from'/'fromName')`
(default sender), `$config->wireMail('module', 'WireMail')` (force core `mail()` instead).

## Hooks

- `WireMailTransport::send` (before/after): the WireMail instance is `$event->object`; after,
  `$event->return` is the count. Core's `WireMail::send` hooks also fire for it.
