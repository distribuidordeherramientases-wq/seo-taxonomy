# Changelog

## 0.1.5 — 2026-12-04 (#3245)
- Prevent pre-init gettext calls when Core registers Mail Pro or reads its optional extension description. Defer translated module registration until `init`, preserving registration, locale-aware descriptions, accounts and mailbox functionality.
- Fix a real cross-plugin regression on STAGING: an early `taxocommerce-mail-pro` WordPress translation notice was prepended as HTML to Dependiente REST responses, causing `Unexpected token '<'` in the browser. Add an isolated regression confirming no early translation/output and correct late module metadata.
- No changes to IMAP/SMTP, credentials, saved accounts, REST routes or Dependiente source code. Deploy only to authorized test installations; no production deployment.

## 0.1.4 — 2026-12-01 (#3159)
- Correct the scope of the IMAP socket-write WPCS annotation and document fixed internal diagnostic exceptions. Add regression coverage proving remote error text cannot become a diagnostic identifier. No changes to transport, classification, localization or stored data. Issue #3159.

## 0.1.3 — 2026-11-30 (#3148)
- Respect administrator locale variants and translate plugin descriptions, header labels, IMAP diagnostics, JavaScript progress and current manuals. Preserve accounts, protocols, saved reports and the independent Pro domain.
- Verify exact and regional locale selection, official-pack precedence, rendered administration labels and POT/PO/MO consistency without contacting mail servers.

## 0.1.2 — 2026-11-29 (#3091)
- Localize Autocheck result labels, statuses, static diagnostics, connection stages and totals in ES/EN/FR/DE/NL. Display saved known account diagnostics in the current administrator locale without changing stored rows, JSON exports, connection checks or mail operations. Regenerate POT/PO/MO and add offline presentation regression. Issue #3091.

## 0.1.1 — 2026-11-27 (#2994)
- Explicit per-account IMAP diagnostic with sequential checks, separate TCP/DNS, TLS, authentication and INBOX results; no messages fetched or sent.
- Validate stored settings and encrypted credentials, invalidate previous results when accounts change, retain only bounded diagnostic codes and dates. SMTP delivery remains untested.

## 0.1.0 — 2026-11-23
- Initial independent TaxoCommerce Mail Pro plugin. Separate account option `tcmailpro_accounts`, classes `TCMAILPRO_*`, and menu page `taxocommerce-mail-pro`.
- Uses the same bounded TLS IMAP/isolated PHPMailer approach as the free Mail Lite source, augmented with server folders, pages, IMAP text search, nonce-guarded actions, safe RFC 6851 UID MOVE, Trash, restoring to Inbox, and read-only message viewing.
- Save accepted SMTP MIME to server Sent folder using IMAP APPEND, with explicit warning when the append fails; messages are not stored by WordPress.
- Includes separate functionality/code checks, JSON export, administrative manual tabs and native WordPress branding.
- Deliberately no permanent deletion, silent migration, cron, background sync, attachment downloads or public endpoints.
- This is a staged test candidate; not an audited third-party IMAP library and not commercially published. Issue #2944.
