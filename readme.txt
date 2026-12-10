=== Sodala Stay Manager ===
Contributors: sodala
Tags: booking, vacation rental, reservation, ferienwohnung, buchungssystem
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Booking system & availability calendar for vacation rentals (Ferienwohnung, FeWo, Ferienhaus), apartments & hotels. Self-hosted, no commission.

== Description ==

Homepage: [sodala.app](https://sodala.app/stay-manager/)

**Direct booking and reservation system for WordPress — self-hosted, GDPR-friendly, no cloud account and no commission fees.**

Sodala Stay Manager is a complete booking calendar and reservation management plugin for **vacation rentals, holiday apartments, holiday homes (Ferienwohnung / Ferienhaus), guest houses (Pension) and small hotels**. Guests check live availability in an interactive availability calendar (*Belegungskalender / Verfügbarkeitskalender*) and submit bookings directly on your WordPress website — while you manage every stay from one visual admin booking timeline.

Everything runs inside your own WordPress database. There is **no cloud portal, no external tracking, no commission per booking and no recurring subscription** for any feature of this plugin.

= Why Sodala Stay Manager =

* **Ideal for holiday homes (Ferienwohnung / Ferienhaus) & small hotels.** Built around real-world hosting needs: check-in/check-out turnover days, seasonal rates, tourist tax (*Kurtaxe*) and multiple apartments or rooms per property.
* **Your data stays yours (GDPR / DSGVO ready).** Every booking lives in your own WordPress database. Zero external API calls, zero analytics, zero third-party fonts or CDNs — see *External services* below.
* **No subscription, no commission.** The core booking plugin is completely free for direct bookings on your site. An optional Pro add-on is available as a one-time purchase, not a yearly fee.
* **Speaks your guests' language.** Booking form, availability calendar and guest emails ship in nine languages, and guests can switch language themselves. Texts you maintain, such as the calendar legend, are stored in your language plus an English version for international guests.
* **Designed to stay readable.** A dense booking timeline with clear status colours, labels and icons, plus a clean frontend form that blends into your WordPress theme.

= Booking calendar and availability =

* **Interactive availability calendar (*Belegungskalender*)** via shortcode — free, partly booked, changeover and fully booked days at a glance
* **Frontend booking form** with date picker, guest count, extras and live price calculation
* **Two-click booking** directly in the admin timeline: click arrival date, click departure date, done
* **Multiple units per accommodation**, for example several holiday apartments (*Ferienwohnungen*) in one house, each with its own name and colour in the timeline
* **Buffer times** before and after each confirmed stay, so cleaning or preparation days stay blocked automatically
* **Short-gap protection**: unbookable gaps shorter than your minimum stay are blocked automatically

= Admin booking cockpit & dashboard =

* **Visual booking timeline** with guest names, units, check-in/check-out turnover view and an optional *available (total)* row
* **Revenue overview tiles**: turnover, open payouts, booking-date revenue and the next amount due
* **Fast filters** for upcoming, pending, unpaid, all and past stays, plus live search across guest name, email and booking number
* **Multi-select** for bulk removal, trash with purge, and starred favourites
* **Stay detail view** with full price breakdown, payment history and direct guest emails

= Flexible seasonal pricing & taxes =

Build your rates from four rule types: **surcharge**, **discount**, **replace base price** and **blocked dates**.

* **Calculation modes** per rule: one-off fixed fee, per night, per person (× nights), per additional guest from the second (× nights), or percentage of the running subtotal
* **Conditions**: length of stay (number of nights), minimum stay, weekdays, months, date range, booking lead time in days, and short gaps
* **Returning-guest discount** triggered automatically from a minimum number of previous bookings by the same email address
* **Seasonal rates** with night-accurate season splits, so stays crossing a season boundary calculate each night accurately
* **Custom booking fields** for extras, options and checkboxes (e.g. breakfast, pets, parking, final cleaning) — with optional prices and tax rates
* **VAT & tax presets**: display gross, net or small-business prices without VAT, with presets for Germany, Austria, Switzerland and international hosts
* **Visitor's tax (*Kurtaxe*) as a pass-through item**, excluded from taxable revenue
* **Live price breakdown** in the frontend booking form before guests submit

= Payments and export =

* **Payment recording** with partial payments, payment methods, notes and a paid-percentage indicator
* **Next amount due** on the dashboard so open deposits and balances stand out immediately
* **Reservation export** as CSV or JSON, including every price item and payment

= Emails and multilingual guests =

* **Customizable email notifications** to guests for booking requests, confirmations, rejections and received payments — plus admin alerts for new requests
* **Custom email templates** alongside built-in notifications for recurring guest info (check-in instructions, directions, key codes)
* **Template editor** supporting HTML and plain-text emails with booking placeholders
* **Bilingual operator texts**: maintain custom labels like the calendar legend in your site language plus English for international guests
* **Language switcher** via shortcode — a DE/EN/ES/FR/IT/JA/NL/PL/PT selector guests can pick directly above the form

= Backup and portability =

* **Settings backup and restore** — export your resources, rates and form configuration and import them on another WordPress site
* **Full data backup** as a ZIP archive including all reservations, accommodations, pricing rules and custom fields

= Nine built-in translations =

Admin interface, booking form, availability calendar **and guest emails** include full translations for **German, English, Spanish, French, Italian, Japanese, Dutch, Polish and Brazilian Portuguese**. Guests can switch language via the `[sodastma_lang_switch]` shortcode or a `?sodastma_lang=` parameter — no WPML, Polylang or extra language plugin required.

= Buchungssystem für Ferienwohnung, Ferienhaus & Pension (Deutsch) =

Sodala Stay Manager ist ein **Buchungssystem und Belegungskalender für WordPress** — gemacht für **Ferienwohnungen (FeWo), Ferienhäuser, Pensionen, Gästehäuser und kleine Hotels**. Gäste prüfen im Verfügbarkeitskalender freie Termine und senden ihre Anfrage direkt über Ihre Website, ohne Portal und ohne Provision. Sie verwalten alle Aufenthalte im Belegungsplan (Zeitstrahl) im Admin-Bereich.

* Saisonpreise, Rabatte, Mindestaufenthalt, Wechseltage und Pufferzeiten für die Endreinigung
* Kurtaxe bzw. Ortstaxe als durchlaufender Posten, MwSt.-Voreinstellungen für Deutschland, Österreich und die Schweiz inklusive Kleinunternehmerregelung (§ 19 UStG)
* DSGVO-freundlich: keine Cloud, kein Tracking, alle Gästedaten bleiben in Ihrer eigenen WordPress-Datenbank
* Oberfläche, Buchungsformular und Gäste-E-Mails sind auf Deutsch verfügbar, Gäste können die Sprache selbst wechseln
* Optional im Pro-Add-on (einmaliger Kauf): Rechnungen mit ZUGFeRD/Factur-X, iCal-Abgleich mit Airbnb und Booking.com, Stripe-Zahlungen

= Optional Pro add-on =

The separate **Sodala Stay Manager Pro** add-on is a one-time purchase (no subscription) adding PDF invoices with ZUGFeRD/Factur-X e-invoicing, online guest payments via Stripe, two-way iCal calendar sync with Airbnb, Booking.com, VRBO and Google Calendar, a statistics module, guest self-service portal, and a mobile PWA cockpit for managing stays on your phone.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from **Plugins → Add New**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Open **Stays → Resources** to create your accommodation and its units.
4. Set prices and rules under **Stays → Settings**, and check **Settings → Taxes** for VAT and price display.
5. Add `[sodastma_availability]` or `[sodastma_booking]` to any page or post.

== Frequently Asked Questions ==

= How do I display the availability calendar? =

Use the shortcode `[sodastma_availability]` on any page or post.

= How do I display the booking form? =

Use the shortcode `[sodastma_booking]` on any page or post. It includes an interactive date picker, so you do not need a separate calendar next to it.

= Can I use the calendar and the booking form on the same page? =

Yes. You can place both shortcodes on one page, or use `[sodastma_booking]` on its own.

= Does the plugin send any data to external servers? =

No. The core plugin contacts no external service at all — no tracking, no analytics, no external fonts or scripts. Everything stays in your WordPress database.

= Does it work for more than one apartment? =

Yes. A resource can hold several units, for example two apartments in one house, each with its own name and colour in the timeline.

= Can I charge visitor's tax (Kurtaxe) correctly? =

Yes. Mark a price rule as a pass-through item and it is shown separately and kept out of the taxable amount. Payments can be flagged as including the pass-through portion.

= Does the plugin create invoices? =

Invoices, including ZUGFeRD/Factur-X e-invoicing, are part of the Pro add-on. The core plugin records payments and exports the underlying data.

= Is it suitable for a holiday flat, vacation rental or Ferienwohnung? =

Yes. Sodala Stay Manager is built for holiday flats, apartments, guest houses and small hotels worldwide — and also fits German-speaking hosts looking for a WordPress *Buchungssystem* and *Belegungskalender* (*Ferienwohnung*, *Ferienhaus*, *Pension*). It supports 9 languages, GDPR/DSGVO-friendly self-hosting without external services, international tax presets (including § 19 UStG small-business option) and visitor's tax / tourist tax (*Kurtaxe*) handling.

= Gibt es ein Buchungssystem für Ferienwohnungen (FeWo) ohne Provision? =

Ja. Der Stay Manager ist ein kostenloses Buchungssystem mit Belegungskalender für Ferienwohnungen, Ferienhäuser und Pensionen. Gäste buchen direkt auf Ihrer WordPress-Website, es fallen keine Provisionen und keine laufenden Gebühren an.

= Is the booking plugin GDPR / DSGVO compliant? =

Yes. No tracking, no analytics, no cookies for marketing, and no third-party fonts or script CDNs are loaded. All reservations and guest records remain solely in your own WordPress database.

= Does it support direct bookings without commission? =

Yes. Guests book directly on your WordPress website with zero commission fees. If you also list on Airbnb, Booking.com or VRBO, two-way iCal calendar sync is available in the optional Pro add-on.

= Is the plugin available in my language? =

It ships with German, English, Spanish, French, Italian, Japanese, Dutch, Polish and Brazilian Portuguese. Guests can switch language themselves, independently of your site language.

== Screenshots ==

1. Admin dashboard: booking timeline per unit, revenue tiles and the list of stays
2. Editing a stay: guest details, dates, unit assignment, status and price
3. Price rules: seasonal rates, discounts, visitor's tax (Kurtaxe), buffer times and short-gap protection
4. Email settings: sender, admin notifications and automatic guest language by country
5. Availability calendar (*Belegungskalender*) as guests see it on your website
6. Booking form with live price breakdown, extras and visitor's tax
7. Tax settings: country presets, VAT rate and small-business option

== External services ==

This plugin does not connect to any external services. All data stays in your own WordPress database. No tracking, no analytics, no external font or script CDNs, and no cloud account is required for any feature.

Online payments via Stripe and two-way calendar synchronization via iCal feeds are not part of this plugin. They are provided by the separate paid add-on Sodala Stay Manager Pro, which declares those services in its own readme.

== Changelog ==

= 1.3.4 =
* Maintenance release, no changes in the core plugin (version aligned with the Pro add-on).

= 1.3.3 =
* Improvement: Added pure stay-night counting (`pure_booked_units_by_day`) separate from buffer, lock-rule, and short-gap blocks for reporting add-ons.

= 1.3.2 =
* Feature: Added an optional setting under "Email Basics & Sending" to automatically log sent `[adminmessage]` guest replies with a timestamp at the top of the reservation's Message field.
* i18n: Updated translations across all 8 supported languages.

= 1.3.1 =
* Performance: Replaced per-day database queries in loops with batch queries for availability and timeline rendering.
* Security: Hardened email HTML sanitizer against DOCTYPE bypasses and sanitized the templates array directly.
* Security: Resolved WordPress Plugin Check (PCP) errors and security/i18n warnings (translators comments, nonce verification, prepared SQL).
* Fix: Debounced payment recording in the admin dashboard and secured check-in/check-out time fallbacks and backup defaults for half-day timeline rendering.
* Docs: Optimized WordPress.org readme SEO and made FAQ phrasing country-neutral.

= 1.3.0 =
* Feature: A "Getting started" checklist on the dashboard leads new installations to their first resource and booking page.
* Feature: A "Settings" link on the Plugins screen.
* Improvement: The hint at the sender address now recommends an address on your own domain, so that confirmation emails stay out of the spam folder.
* Improvement: Tab labels in the settings can wrap on narrow screens.
* Improvement: New extension point in the general settings for add-ons.
* Fix: The night count in the price header of the booking form is now translated (it was always shown in German).
* Fix: In English the dashboard showed "1 adults" for a single guest.

= 1.2.2 =
* Maintenance release, no changes in the core plugin (version aligned with the Pro add-on).

Older versions are listed in changelog.txt.

== Upgrade Notice ==

= 1.1.1 =
Security hardening of database queries (prepared statements throughout). Recommended for all users.

= 1.1.0 =
Important: identifiers were renamed to the prefix `sodastma` (no automatic data migration is included). Back up your database first, update Core and Pro together, then update the Stripe webhook URL, iCal feed URLs and reinstall the mobile app. Shortcodes are now `[sodastma_*]`.
