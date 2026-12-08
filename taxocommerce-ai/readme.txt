=== TaxoCommerce AI ===
Contributors: davidperezmartorell
Tags: ai, openai, integration, automation, administration
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Optional AI connection and usage monitoring foundation for TaxoCommerce.

== Description ==

Independent infrastructure for future AI features. Detects installed TaxoCommerce plugins, shows their activation state, allows administrators to authorize each individually and displays registered capabilities and usage. The optional Auditor integration provides a local recommendations view. No remote operation is registered in another plugin and no catalog or customer content is changed.

* Optional OpenAI Responses API connection and explicit structured connection test.
* Server-only API key via TCAI_OPENAI_API_KEY in wp-config.php.
* Configurable model, input/output token rates, output limit and estimated monthly budget.
* Admin-only request contract, strict structured output, local validation and no automatic execution.
* Per-plugin request counts, tokens, errors, estimated costs and unconfirmed reserved costs; 12 UTC calendar months and last 100 technical records.
* User and technical manuals, local functionality check and bounded static Code Check with JSON exports.
* No WooCommerce or Core dependency. No external connection by default.
* Optional Auditor 0.3.29+ product AI recommendations: authorize Auditor under Integrations, then open its saved Products report. The same nine local recommendation rules run without an API key, requests or cost. No content is sent or changed. Unauthorizing Auditor or disabling AI removes the view.

Costs are estimates, not actual OpenAI invoices or subscription credit balances. Input cache discounts are not assumed. Failed or incomplete responses without usage retain a conservative reservation; no automatic retry. Configure provider-side controls and review actual billing. The connection test sends a small fixed instruction, not store data.

== External services ==

This initial release deliberately uses a single direct OpenAI Responses API adapter rather than assuming the WordPress 7.0 AI Client and a separately installed provider connector are available. It supports WordPress 6.7+, exact provider response and token-usage contracts, and the configured single-provider accounting. On WordPress versions offering wp_supports_ai(), the native site-wide AI opt-out is respected; the WP_AI_SUPPORT false constant also blocks requests. The Plugin Check AIProvider recommendation is documented with a narrowly scoped inline exception on the fixed endpoint, not a global disabled check. A native Connector adapter can be evaluated separately before wider release.

If an administrator explicitly tests the connection or an authorized future integration requests AI, the plugin sends a request to https://api.openai.com/v1/responses. The model, instructions and input are sent with the administrator's API credential, and store=false. The initial edition sends only a fixed test message. The API can incur charges. OpenAI terms: https://openai.com/policies/ ; privacy: https://openai.com/policies/privacy-policy/ ; pricing: https://openai.com/api/pricing/. No API key, prompt or generated text is persisted in the technical history. This plugin does not obtain the OpenAI credit balance.

== Installation ==

1. Install and activate TaxoCommerce AI using WordPress.
2. Open TaxoCommerce Core > TaxoCommerce AI > API connection when Core is active, or TaxoCommerce AI > API connection when installed independently.
3. Set TCAI_OPENAI_API_KEY in the server's wp-config.php, outside GitHub. Configure your model and its current rates, positive budget and output limit.
4. Explicitly test the connection. This is a paid API operation if free credits are unavailable.
5. Review Integrations, Usage and costs, and Checks. Authorization alone never makes requests.

== Frequently Asked Questions ==

= Does this version automatically improve descriptions or update stock? =

No. Auditor recommendations are local, read-only suggestions; future external operations need an explicit contract, authorization and local validation.

= Do I need Core or WooCommerce? =

No.

= Can I use my ChatGPT subscription as an API key? =

No. Use an OpenAI API project key and check the API billing and credit balance separately.

== Changelog ==

= 0.1.2 =
* Optional Auditor integration: move the existing product recommendation rules and view to AI, use the authorized read-only report extension hooks, advertise local capability at zero API cost, and preserve the original report, evidence, edit links, bounded sample and 200-row display. No remote operation, data modification or request. Refs #3325.

= 0.1.1 =
* Integrate the AI menu with the TaxoCommerce family when Core is active; preserve independent administration otherwise.

= 0.1.0 =
* Initial optional AI infrastructure, explicit connection test, integration authorization, accounting, manuals and local checks.

= Vocabulary Pro integration =

Vocabulary Pro 0.1.4 registers an optional structured semantic product review. Authorization is explicit in the AI Integrations screen; each review uses the existing API settings and usage budget. Review results are diagnostics only and do not modify product data. Legacy Auditor local recommendations remain available.

= Read-only request preview =

Registered integrations can preview the exact serialized request byte size, approximate input token count, conservative budget reservation and authorization state without sending an API request. This is not a token counter or a provider billing limit. Preview never locks, reserves credits or writes to the usage ledger.
