## [0.1.1] - 2026-12-07 - Integrated candidate corrections (#3371)

- Keep portable import screens and previews read-only; serialize actual application and validate its plan under the write lock.
- Validate the product filter form where its POST fields are read.
- Use one translation domain and ES/EN/FR/DE/NL catalogs for both internal services, loaded at init.
- Add behavior regressions for portable imports, canonical write guards and translation loading.
- Real WordPress/WooCommerce transition validation remains required before production use.

## [0.1.0] - 2026-12-07 - Integrated development candidate (#3371)

- Vocabulary 0.3.31 and Auditor 0.3.34 as internal services, one activation and administration.
- Shared product analysis and conservative improvements; no automatic AI calls.
- Preserve canonical schema, options, report paths, legacy routes and hooks.
- Original packages remain unchanged. No production migration or deployment.
