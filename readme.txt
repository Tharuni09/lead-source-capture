=== Lead Source Capture ===
Contributors: tharuni
Tags: utm, gclid, lead tracking, google ads, attribution
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See which ad, campaign and keyword brought in every form lead. Saves GCLID, MSCLKID, FBCLID and UTM tags with each submission.

== Description ==

Lead Source Capture remembers where each visitor came from and attaches it to every form they submit, even if they browse other pages first.

* Captures Google, Microsoft, Meta, TikTok and LinkedIn click IDs, UTM tags, landing page and referrer
* First touch and last touch
* Lead Sources screen with channel summary and CSV export
* Adds the lead source to admin notification emails
* Exports leads as a Google Ads offline conversion upload file (enhanced conversions for leads, or click ID only)
* Works with Contact Form 7, Gravity Forms, WPForms and Elementor Pro forms

== Installation ==

1. Upload the plugin and activate it.
2. Visit your site from a test link, for example `/?utm_source=test&gclid=test`, and submit a form.
3. Open **Lead Sources** in wp-admin.

== Frequently Asked Questions ==

= Does it set cookies? =

One first-party cookie, `lsc_touch`, with marketing parameters only. Enable "Wait for consent" and call `LSC.consent()` from your consent banner if you need opt-in.

= How do I get the values into my form plugin's own entries? =

Add a hidden field and give it the CSS class `lsc-gclid` (or `lsc-utm_campaign`, `lsc-first-landing_page` and so on).

== Changelog ==

= 0.2.0 =
* Google Ads offline conversion export: enhanced conversions for leads (GCLID + SHA-256 hashed email, 63 days) and click-ID-only (90 days).
* Hide empty click ID cells.

= 0.1.0 =
* First release.
