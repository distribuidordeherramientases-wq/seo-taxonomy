## 0.1.4 - 2026-11-30

- Add an independent responsive corporate header with the official link, expandable version history, version and release date, matching the family layout without depending on Core or Tasks Pro.
- Translate the header labels in English, Spanish, French, German and Dutch. Preserve all task workflows and existing data. Refs #2967.

## 0.1.3 - 2026-11-23

- Fix `WordPress.WP.I18n.MissingTranslatorsComment` for read task count and total tasks in the administration interface.
- Add `Tested up to: 7.1` to the WordPress.org `readme.txt` header.
- Explain and narrowly suppress false-positive `WordPress.DB.DirectDatabaseQuery.NoCaching` on guarded UPDATE and DELETE mutations; task listing remains uncached, so no stale cache is introduced.
- No table changes, migrations, removed capabilities, Core dependency or Pro data access.

## 0.1.2 - 2026-11-23

- Lite is fully standalone: no TaxoCommerce Core registration and no automatic menu nesting.
- Added local user manual as a separate tab with basic instructions, privacy and migration warning.
- Listed technical manual and Code Check as Pro-only features; functional Autocheck remains available in Lite.
- Fixed Autocheck false failure on plugin-version update with unchanged database schema.
- Preserved Lite task data, table name and plugin slug; no migration or destructive actions.

## 0.1.1 — 2026-11-23

- Integración opcional en TaxoCommerce Core: aparece como una extensión distinta de Tasks Pro.
- El menú se anida bajo Core cuando está activo y sigue siendo autónomo cuando no lo está.
- Se mantienen tabla y datos separados del plugin Tasks Pro y el motor gratuito de gestión de tareas.

# TaxoCommerce Tasks Lite - Changelog

## 0.1.0 - 2026-11-23

- Initial independent pilot based on the Tasks Pro data model and core task workflow.
- Unlimited manual task CRUD, basic statuses, priorities and start/due dates.
- Local administration, read-only Autocheck and JSON diagnostic export.
- A single informational tab describes the separately distributed Pro product.
- No Pro classes, blocked premium implementations, licensing checks, external code downloads or remote tracking.
- Uses an isolated task table for side-by-side testing with the current full edition. No live data migrations.
