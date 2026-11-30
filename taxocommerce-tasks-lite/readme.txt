=== TaxoCommerce Tasks Lite ===
Contributors: davidperezmartorell
Tags: tasks, productivity, management, agenda, workflow
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free private task manager for WordPress: unlimited tasks with statuses, priorities and dates. No WooCommerce dependency.

== Description ==

TaxoCommerce Tasks Lite is a standalone WordPress administration tool for simple private task management. There are no task quotas, subscription checks, external API requests or hidden premium code.

* Create, edit and delete an unlimited number of tasks.
* Record a title, description, status, priority, start date and due date.
* View tasks in a paginated list and filter by status.
* Run read-only functional Autocheck tests and export their results as JSON.
* Consult the user manual from a dedicated administration tab.
* No additional plugins, WooCommerce store, or external account required.
* English, Spanish, French, German and Dutch translations are bundled.

A separate Tasks Pro product provides custom categories, user assignment, a calendar, dashboards, advanced filtering, a technical manual and Code Check. The "Pro features" tab only provides information and a link to the developer's site. No Pro functionality or locked code is shipped with Lite.

== Installation ==

1. Upload and install the plugin ZIP under Plugins > Add New > Upload Plugin.
2. Activate "TaxoCommerce Tasks Lite".
3. Open "Tasks Lite" in the WordPress administration sidebar.
4. Create a task, change its status, consult the User manual and run Autocheck.

== Frequently Asked Questions ==

= Does Lite need the full Tasks plugin? =

No. Lite is standalone and stores its own tasks.

= Can I install Lite next to my current full/Pro Tasks plugin? =

Yes. This initial Lite pilot intentionally uses a separate plugin folder, menu and task table to avoid overriding the existing full edition. Tasks are not synchronized between Lite and Pro in this pilot. A future transition to a shared Lite + Pro architecture must include a dedicated data migration.

= Does it change or delete my existing Tasks Pro data? =

No. Lite uses a separate database table ending in `tctasks_lite_tasks`. Deactivation and uninstall do not drop this table; it can be backed up and managed by the site owner.

= Who can manage tasks? =

Only administrators with the WordPress `manage_options` capability. No public page, REST endpoint or data transfer is created.

== Changelog ==

= 0.1.4 =
* Add a responsive standalone administrative header with release information, official page and collapsible version history.
* Translate the header labels; no changes to task data, operations or permissions.

= 0.1.3 =
* Added translator notes for numeric diagnostic and total-count labels.
* Declared the tested WordPress version in readme.txt.
* Documented that update/delete database writes are not cacheable reads, without changing data access or task operations.
* Updated Lite release metadata; no database schema, dependencies or Pro integration changes.

= 0.1.2 =
* Added in-plugin user manual, clear Pro-only technical manual and Code Check descriptions, and independent navigation without Core integration. Fixed Autocheck release-version mismatch after updates.

= 0.1.1 =
* Independent test distribution and initial optional family registration (removed in 0.1.2).

= 0.1.0 =
* Initial isolated Lite pilot derived from the existing Tasks data model: core task CRUD, status/priority/date handling, paged list, Autocheck and optional Pro product information.
