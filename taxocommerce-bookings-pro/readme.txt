=== TaxoCommerce Bookings Pro ===
Contributors: davidperezmartorell
Tags: bookings, appointments, calendar, services, woocommerce
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent Pro pilot for WooCommerce service appointments and time availability.

== Description ==

Turn private virtual simple WooCommerce products into test appointments. Set the duration and time buffers directly on each product. Define a professional's working hours and let authorized test users select an available date and time. No TaxoCommerce Core, Lite, or Vocabulary plugin is required.

= Key Features =

* Native WooCommerce product metadata; no duplicated catalogue.
* Weekly split shifts, breaks, date/time blocks, advance notice and reservation horizon.
* Private booking form and single shared professional calendar; day, week and month list views.
* Server-side validation and unique five-minute InnoDB occupancy keys to prevent overlapping appointments.
* Administrator cancellation, activity log, internal functionality and PHP checks, JSON report, bundled manuals, localized interface and family branding.

= Pilot limitations =

Private virtual simple products only. Authorized logged-in test users only. No live orders, payments, emails, deposits, public checkout, automatic scheduling or external calendars. One shared resource. Duration/buffers use five-minute increments. Days with daylight-saving transitions are closed. The initial service selector is limited to 100 private simple products; administration lists at most 500 appointments per period. Commercial readiness, live concurrent database testing and actual store behavior must be validated separately.

== Installation ==

1. Install and activate WooCommerce, then upload and activate the independent Pro ZIP in a test site.
2. Open Bookings Pro (under TaxoCommerce Core when present, or the standalone menu).
3. Review Availability and Autotest. Confirm the WordPress timezone and valid InnoDB storage.
4. In Services, click Create private pilot. It creates five fictional private virtual products and a private page; it does not edit existing products.
5. Open the customer booking pilot while signed in as an authorized test administrator. Select service/date/time, confirm and verify the booking in Agenda. Cancel it to release the time.
6. Read the User manual and Technical manual. Do not enable actual checkout or use in production.

== Frequently Asked Questions ==

= Does this plugin require Core or Lite? =

No. It depends only on WordPress and WooCommerce.

= Are actual orders or payments created? =

No. This version deliberately disables purchase of its pilot services and records test appointments only.

= Where are service durations stored? =

In native WooCommerce product metadata using the WooCommerce CRUD API.

= What prevents simultaneous appointments? =

The server recalculates availability. A single atomic InnoDB insert reserves unique five-minute UTC occupancy keys covering preparation, service and travel. Conflicting inserts fail rather than creating duplicate reservations.

== Changelog ==

= 0.1.1 =
- Correct global constant prefixes for WordPress Plugin Check; preserve booking data, private access, and functionality. Authorized manual installation in STAGING via a separate target, without installing on Focazul or production in that run (#3583).

= 0.1.0 =
* Initial private Pro pilot, native service metadata, working hours, atomic reservations, administrative calendar, logs, internal checks, manuals and translations. Issue #3583.
