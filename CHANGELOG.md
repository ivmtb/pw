v0.2
1. MCP module - added mcp tab to the template edit screen
2. Updated gitignore to include new runtime and build files
2. Pdf moudle, pdf skill, update agents.md. claude.md...
3. Validation module (somnambulist/validation) for custom endpoint input, with page/unique rules, processwire-validation skill + smoke test; ApiRouter docs and skill updated
4. Validation module. Validation skill, api-router skill updated with new validation workflows and examples
5. Mailer module: emails from PHP/HTML templates (layout, inlined CSS, text version, attachments, attachPdf) sent through the installed WireMail module; default, invoice, offer, password-reset and user-invite templates with previews and test sending in the settings; redirectTo for staging; processwire-mailer skill; AGENTS.md, CLAUDE.md and Pdf docs updated
6. WireMailTransport module: delivers all WireMail email through Symfony Mailer (custom SMTP, Amazon SES, Resend); credentials for each saved in the module settings (secrets write-only), active service chosen there; cc/bcc, sendSingle, errors in the wiremail log, test email; processwire-wiremail skill; DEPLOY.md email section; Mailer logs transport errors and its vendor pinned to PHP 8.2
7. Money module: exact money arithmetic with brick/money (amounts as decimal strings, rounding per currency, VAT on net and VAT-inclusive prices, document totals with VAT per rate or per line, split/allocate, formatting with a settings preview); processwire-money skill + smoke test; Pdf totals() now computed by Money (Pdf requires Money); AGENTS.md and CLAUDE.md updated