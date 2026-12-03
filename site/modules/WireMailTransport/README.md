# WireMail Transport

Sends all of the site's email through a real mail service: **your own SMTP server**, **Amazon
SES** or **Resend**. Once installed, every email ProcessWire sends goes through it: invoices
and notifications from the Mailer module, password resets, and email from other modules.

## Install

1. Modules → Refresh → install **WireMail Transport**.
2. Modules → Configure → WireMail Transport: fill in the service you use, choose it as
   **Active service**, save, and press **Send test email**.

## Settings

| Section | What to enter |
|---|---|
| **Active service** | Which service sends: Server mail, SMTP, Amazon SES, Resend, or Don't send |
| **SMTP (custom server)** | Host, port, encryption (STARTTLS on 587 or SSL/TLS on 465), user name, password. Works with any SMTP server: your hosting, Microsoft 365, Google Workspace, Mailgun, Postmark… |
| **Amazon SES** | Access key ID, secret access key, region |
| **Resend** | API key |
| **Send a separate email to each recipient** | Off: one email to everyone in To, who see each other. On: each gets their own |

You can fill in several services and switch between them with **Active service**; the others
stay saved.

Passwords and keys are never shown again after saving. Leave the field empty to keep the
saved one, type a new one to replace it, or type `-` to remove it.

"Server mail" uses the server's own mail program, like plain ProcessWire. In DDEV that is
Mailpit (`ddev mailpit`); the production Docker container has none, so choose a real service
there.

The settings are stored in the database. When a database is copied to another server, its
email settings come with it: check this page after copying.

Your domain must allow the service to send for it (SPF and DKIM DNS records, from your
provider's setup page), or email ends in spam.

Errors are logged in Setup → Logs → wiremail.
