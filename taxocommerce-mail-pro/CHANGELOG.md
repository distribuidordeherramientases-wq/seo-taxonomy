# Changelog

## 0.1.7 — 2026-12-13 (#3594)
- Remove the artificial account quota and require administrator permissions plus valid GET nonces before opening private mailbox data, including message navigation and reply forms. Preserve mail settings and functionality.

## [0.1.6] — 2026-12-08 — Registro técnico sin i18n innecesaria (#3433)

- El registro técnico opcional en Core utiliza metadatos estáticos sin solicitar traducciones. Se conserva la traducción en la presentación administrativa y las funcionalidades existentes.

## 0.1.5 — 2026-12-04 (#3245)
- Guard the two translated metadata descriptions before init to prevent PHP notices contaminating REST JSON. Module registration timing and mail functionality remain unchanged.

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
