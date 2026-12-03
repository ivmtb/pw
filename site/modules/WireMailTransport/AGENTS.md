# WireMailTransport

Utility module: a `WireMail` subclass that delivers **every** email of the site (`wireMail()`,
`$mail`, the Mailer module, core and third-party modules) through
[Symfony Mailer](https://symfony.com/doc/current/mailer.html): SMTP (any server), Amazon SES or
Resend. Once installed, ProcessWire uses it automatically for `$mail->new()`. No schema,
endpoints, abilities or hooks; does not follow Blueprint.

Composing emails (templates, layout, attachments from PDFs) is the **Mailer** module's job;
this module only delivers. Workflows (configure, test, debug, add a provider): the
`processwire-wiremail` skill (`.agents/skills/processwire-wiremail/`). PHP API: [API.md](API.md).

## Structure

```
site/modules/WireMailTransport/
├── WireMailTransport.module.php   cc(), bcc(), ___send(), getErrors(), services(), dsn(), maskedDsn(), transport()
├── WireMailTransport.config.php   settings: active service, credentials per service, sendSingle, Send test email
├── composer.json                  symfony/mailer, amazon-mailer, resend-mailer, http-client (platform PHP 8.2)
└── vendor/                        committed to git
```

## Configuration

Everything is in Modules → Configure → WireMail Transport. Credentials for every service are
saved side by side; **Active service** picks the one that sends:

| Service (`service`) | Settings | Built DSN |
|---|---|---|
| `native` (default) | — | `native://default`: PHP's `sendmail_path`, like core WireMail (DDEV: Mailpit) |
| `smtp` | `smtpHost`, `smtpPort` (empty: 587 / 465), `smtpEncryption` (`starttls`, `ssl`, `none`), `smtpUser`, `smtpPassword` | `smtp://user:pass@host:587?require_tls=true`, `smtps://…:465`, `smtp://…?auto_tls=false` |
| `ses` | `sesAccessKey`, `sesSecretKey`, `sesRegion` | `ses+api://KEY:SECRET@default?region=…` |
| `resend` | `resendApiKey` | `resend+api://KEY@default` |
| `null` | — | `null://null`: discard all email |

`sendSingle`: one message per To recipient instead of one to all; Cc/Bcc go with the first.
Sender defaults are core's: `$config->wireMail('from'/'fromName')`, then `$config->adminEmail`,
then `processwire@{host}` (the Mailer module sets its own From).

Settings live in the database, so a database copy (the deploy seed, a production dump pulled
to local) carries the active service and credentials with it. After copying a database, check
this page: switch local copies to `native` or `null`, set production's credentials on
production.

## Rules

- **Secrets are write-only** (`smtpPassword`, `sesSecretKey`, `resendApiKey`,
  `WireMailTransport::secretSettings`): their inputs are named `_{setting}` so ProcessWire
  doesn't store or render them; `handleSecrets()` saves a typed value, `-` removes it, empty
  keeps it. Never render a secret, put one in a migration or commit one.
- **Never log or show the raw DSN.** Use `maskedDsn()`.
- **Don't save production credentials in a local database you export as the seed**
  (`docker/seed/` is committed).
- **Behaves like WireMail.** Same API, sanitizing and blacklist; `send()` returns the number of
  To recipients sent to (0 on failure). Additions: `cc()`, `bcc()`, `getErrors()`. `param()` is
  ignored (only for PHP `mail()`).
- **Errors are logged** to the `wiremail` log (masked DSN, recipients, subject, error) and
  returned by `getErrors()`; `send()` never throws. A missing setting (no host, no key) is an error.
- **Headers:** `header('Cc'|'Bcc', …)` become real recipients, `header('Reply-To', …)` the
  reply-to; From/To/Subject/Date/Message-ID/MIME headers set with `header()` are ignored.
- **The transport is created once per request and DSN** (one SMTP connection for many emails).
- **Another provider:** `composer require symfony/{provider}-mailer`, add it to `services()`,
  `dsn()`, its settings (secret names in `secretSettings`) and a fieldset in the config, plus
  the docs and skill. Test with Send test, commit `vendor/` and `composer.lock`. Keep
  `config.platform.php` at the lowest PHP the module supports.
- **Updating:** `ddev exec -d /var/www/html/site/modules/WireMailTransport composer update --no-dev`,
  send a test through Mailpit (SMTP and native), commit `vendor/` and `composer.lock`.

## Checking it

```bash
cat <<'EOF' | ddev exec php index.php --at-stdin
$m = $mail->new();
echo $m->className(), ' ', $m->maskedDsn(), "\n";
echo $m->to('a@x.test')->cc('b@x.test')->subject('Test')->body('Hi')->send(), ' ', json_encode($m->getErrors()), "\n";
EOF
```

To test the SMTP path locally: service SMTP, host `127.0.0.1`, port `1025`, encryption None
(Mailpit). Mailpit shows envelope-only recipients as a `Bcc:` header; the sent message has none.
