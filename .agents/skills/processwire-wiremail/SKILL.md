---
name: processwire-wiremail
description: Workflows for the WireMailTransport module (site/modules/WireMailTransport), the WireMail subclass that delivers all of the site's email (wireMail(), $mail, the Mailer module, core and third-party modules) through Symfony Mailer over a custom SMTP server, Amazon SES or Resend, with credentials for each saved in the module settings and one active service. Use when setting up or switching outgoing email delivery for an environment (DDEV, staging, production, Docker/Dokploy), choosing between SMTP, SES and Resend, entering or rotating SMTP passwords and API keys, testing delivery, using cc/bcc with wireMail(), adding another email provider, handling email settings after copying a database or exporting the deploy seed, or debugging email that isn't delivered, fails with a transport error, lands in spam, or goes through the wrong module.
---

# Email delivery (WireMailTransport module)

## Source of truth

- `site/modules/WireMailTransport/AGENTS.md`: settings, built DSNs, rules.
- `site/modules/WireMailTransport/API.md`: methods and setting keys.
- Composing emails (templates, attachments) is the Mailer module: `processwire-mailer` skill.

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **Credentials live in the module settings**, one section per service; **Active service**
  chooses. Secrets (`smtpPassword`, `sesSecretKey`, `resendApiKey`) are write-only: never
  render, log, migrate or commit them. Use `maskedDsn()` for display.
- **Settings travel with the database.** The deploy seed (`docker/seed/`, committed) is a local
  dump: don't save production secrets locally before exporting it, and check the page after
  any database copy.
- **No sending code in features.** Features call Mailer (or `wireMail()`); this module is the
  only place that talks to SMTP/SES/Resend.
- **`send()` never throws.** Check the return value and `getErrors()` / the `wiremail` log.

## 1. Set up an environment

| Environment | Active service |
|---|---|
| DDEV | Server mail (goes to Mailpit). To test SMTP: SMTP, host `127.0.0.1`, port `1025`, encryption None |
| Staging | The real service plus Mailer's `redirectTo`, or Don't send |
| Production, own SMTP | SMTP: host, 587 + STARTTLS (or 465 + SSL/TLS), user, password |
| Production, Amazon SES | Amazon SES: IAM user with `ses:SendEmail`/`ses:SendRawEmail`, domain verified, out of the SES sandbox, region |
| Production, Resend | Resend: API key, domain verified in Resend |

Steps:

1. Modules → Configure → WireMail Transport (install it first if needed). If the page says
   `$mail->new()` uses another module, uninstall that one or set
   `$config->wireMail('module', 'WireMailTransport')`.
2. Fill in the service's section, choose it as **Active service**, save. The "In use" line under
   the dropdown shows the masked connection or what is missing.
3. **Send test email** (your user needs an email address).
4. DNS for the From domain: SPF and DKIM records from the provider (and DMARC), or mail ends in
   spam. The From address (Mailer settings) must be on that domain.

Rotating a secret: type the new value in its field and save (empty keeps the old one, `-` removes it).

## 2. After copying a database

| Copy | Do |
|---|---|
| Local → production (first deploy seed) | Open the page on production, choose the real service, enter its secrets, send a test |
| Production → local (debugging) | Immediately set Active service to Server mail or Don't send, so local can't email real clients |
| Exporting the seed | Make sure no production secrets are saved locally (`ddev export-db` includes module settings) |

## 3. Send with cc/bcc without Mailer

```php
$m = wireMail();
$sent = $m->to($client->email, $client->title)->cc($accounting)->bcc($archive)
	->subject($subject)->bodyHTML($html)->attachment($file)->send();
if (!$sent) $this->wire()->log->error('Mail failed: ' . implode('; ', $m->getErrors()));
```

Prefer the Mailer module for anything with a layout or template.

## 4. Test delivery

```bash
cat <<'EOF' | ddev exec php index.php --at-stdin
$m = $mail->new();
echo $m->className(), ' via ', $m->maskedDsn(), "\n";
echo $m->to('a@x.test, b@x.test')->cc('c@x.test')->subject('Test čćđ')->bodyHTML('<p>Hi</p>')->send(), "\n";
print_r($m->getErrors());
EOF
ddev exec 'curl -s http://127.0.0.1:8025/api/v1/messages' | head -c 600
```

Check in Mailpit: To names, Cc, attachments, subject encoding. Mailpit shows Bcc recipients as a
`Bcc:` header from the envelope; the message itself doesn't carry one. To check another
service's settings without sending: `$m->maskedDsn($m->dsn('ses'))` and
`\Symfony\Component\Mailer\Transport::fromDsn($m->dsn('ses'))` (builds it, no network).

## 5. Add another provider

1. `ddev exec -d /var/www/html/site/modules/WireMailTransport composer require symfony/{name}-mailer`
   (Postmark: `postmark-mailer`, Mailgun: `mailgun-mailer`, Brevo: `brevo-mailer`…).
2. Module: add it to `services()`, a `case` in `dsn()` (its DSN format is in the bridge's README),
   `@property` lines, and secret setting names to `secretSettings`.
3. Config: defaults in `getDefaults()`, a `serviceFieldset()` with its fields (`secretField()` for keys).
4. Docs: tables in `AGENTS.md`, `README.md`, `API.md` and this skill.
5. Test (4), commit `vendor/` and `composer.lock`.

## 6. Debug

| Symptom | Check |
|---|---|
| `send()` returns 0 | `$m->getErrors()`, `wiremail` log (also Mailer's `mailer` log line) |
| "SMTP host is not set" / "API key is not set" | The active service's section is incomplete |
| `Connection could not be established` | Host/port wrong, or the server blocks outgoing SMTP (common on cloud servers): use Amazon SES or Resend (HTTPS) |
| TLS error on port 587 | Server has no STARTTLS: try SSL/TLS on 465; None only for local servers |
| `Expected response code 235` / authentication failed | User or password wrong; some providers need an app password |
| SES `MessageRejected: Email address is not verified` | SES sandbox or unverified domain/From address |
| Resend 403 / domain not verified | Verify the domain in Resend; From must be on it |
| Page says "uses X, not this module" | Another WireMail module wins: uninstall it or `$config->wireMail('module', 'WireMailTransport')` |
| Nothing sent on production, works in DDEV | Active service is Server mail (from the seed): the container has no sendmail |
| Local copy emailed real clients | Production database copied locally with its service active: see 2 |
| Delivered but in spam | SPF/DKIM/DMARC for the From domain; From not on the verified domain |
| Recipients see each other | Several To addresses in one message: `sendSingle`, Bcc, or one send per recipient |
| `Symfony Mailer is missing from vendor/` | `site/modules/WireMailTransport/vendor/` not deployed: it is committed, check `.gitignore` |
