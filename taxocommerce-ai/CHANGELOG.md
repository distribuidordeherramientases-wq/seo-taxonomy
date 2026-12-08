## [0.1.4] - 2026-12-08 - Read-only request preflight (#3410)

- Expose an admin-only API-free estimate for registered operations: actual request bytes, approximate input tokens, budget reservation, configuration and authorization status.
- Share one canonical serialized JSON request between simulation and paid transport to prevent cost-estimation drift.
- No HTTP, locks, ledger changes or extra API calls from simulation; existing credit accounting and safety guards unchanged.

## [0.1.3] - 2026-12-07 - Vocabulary Pro integration (#3392)

- Recognize integrated Vocabulary Pro as an authorized host for the existing Auditor AI recommendations view.
- Keep legacy Auditor compatibility and preserve the generic structured request, permissions and usage accounting.
- Vocabulary Pro registers its semantic product evaluation dynamically; no calls on installation or activation.

# Changelog

## 0.1.2 — 2026-12-06 (#3325)

- Optional Auditor integration: move the existing product recommendation rules and view to AI, use the authorized read-only report extension hooks, advertise local capability at zero API cost, and preserve the original report, evidence, edit links, bounded sample and 200-row display. No remote operation, data modification or request.

## 0.1.1 — 2026-12-06 (#3320)

- Register AI inside the TaxoCommerce Core administration menu when Core is active; retain standalone access otherwise, with unchanged permissions and page URL.
- Regression coverage for both menu registration paths.

## 0.1.0 — 2026-12-06 (#3317)

- Independent TaxoCommerce AI foundation, native installed-plugin discovery, explicit per-plugin opt-in and empty capability registry.
- Fixed OpenAI Responses API connection, server-only credentials, explicit paid test, strict JSON contract and local validation.
- Estimated USD costs, UTC monthly counters, bounded technical history, fail-closed authorization and budget reservation.
- Corporate header, user/technical manuals, functionality and static code checks, JSON exports and offline regression.
- No changes to other plugins, no automatic requests, frontend endpoints, commercial gateway, tools or store-data updates.

- Honor the WordPress site-wide AI opt-out; document the specific AIProvider advisory for the deliberate direct OpenAI Responses transport and WordPress 6.7+ support. No globally disabled check.
