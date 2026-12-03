# Mailer

Sends the site's emails (invoices, offers, invitations, password resets, notifications) from
ready templates, with the company's logo, colour and footer on every one. Each email has an
HTML version that looks right in Gmail, Outlook and Apple Mail, and a plain-text version.
Files and PDFs can be attached.

| Template | What it is |
|---|---|
| `default` | A generic message: heading, text, optional button |
| `invoice` | Cover email for an invoice, with the amount, due date and payment details |
| `offer` | Cover email for an offer, with the total and validity date |
| `password-reset` | Link to set a new password |
| `user-invite` | Invitation to a new user account |

All wording can be translated per email, and a site can replace any template (or the shared
layout) with its own by putting a file of the same name in `site/mail/`.

## Install

Modules → Refresh → install **Mailer**. Everything it needs is in the module's folder.

Mailer writes the emails; **another module delivers them**. Without one, ProcessWire uses the
server's `mail()`, which works for testing but often ends in spam. For production install an
SMTP module such as [WireMail: SMTP](https://processwire.com/modules/wire-mail-smtp/) and
enter your mail server or email provider's SMTP details there. Mailer uses it automatically.

## Settings

Modules → Configure → Mailer:

- **Sender**: From address and name, Reply-To. The From address must be allowed by your mail
  server or provider, usually an address on your own domain.
- **Brand**: name, link, logo (a PNG or JPG web address), button colour, footer text.
- **Date format, decimal point, thousands separator**: `03.12.2026` and `1.234,50` by default.
- **Redirect all email to**: for test servers, every email goes to this one address instead.
- **Log sent email**: one line per email in Setup → Logs → mailer.

## Previewing templates

Modules → Configure → Mailer lists all templates with **HTML** and **Text** previews and a
**Send test** button that emails the template to you. Previews use the sample data in each
template's `{name}.sample.php` file.

## Using it from code

```php
$mailer = $modules->get('Mailer');
$mailer->template('invoice', $data)->to($client->email)->attachPdf('invoice', $data, 'Invoice.pdf')->send();
```

See `API.md` for the full API and the data each template expects.
