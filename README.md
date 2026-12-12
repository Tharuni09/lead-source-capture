# Lead Source Capture

A WordPress plugin that tells a small business **which ad, campaign and keyword brought in every lead**, and keeps the Google Ads click ID so the lead can be uploaded back to Google Ads as an offline conversion.

Most small-business sites lose this data. A visitor clicks an ad, browses three pages, then fills in the contact form. By then the `gclid` and UTM tags are gone from the URL, so the lead arrives as an anonymous email. Lead Source Capture fixes that.

![Lead Sources screen](docs/lead-sources-admin.png)

![Google Ads export](docs/google-ads-export.png)

## What it does

- **Remembers the source** of each visitor: Google, Microsoft, Meta, TikTok and LinkedIn click IDs (`gclid`, `gbraid`, `wbraid`, `msclkid`, `fbclid`, `ttclid`, `li_fat_id`), all UTM tags, landing page and referrer.
- **Keeps first and last touch.** The first visit is never overwritten. The last touch updates when the visitor comes back through another ad or site.
- **Attaches the source to every form submission** as hidden fields, including AJAX forms and forms loaded after the page.
- **Saves every lead** to a **Lead Sources** screen in wp-admin, with a channel summary (Google Ads, Microsoft Ads, Organic search, Referral and so on), filters and CSV export.
- **Sends leads back to Google Ads.** One click downloads an offline-conversion upload file, so Smart Bidding learns which clicks became real leads:
  - *Enhanced conversions for leads* (Google's recommended method): the GCLID when known, plus the lead's email normalized to Google's rules and SHA-256 hashed before it leaves the site. Covers the last 63 days.
  - *Click ID only*: Google's standard GCLID template, covering the last 90 days.
  - If a visitor came back later without an ad click, the GCLID from their first visit is credited. Click IDs that look malformed are rejected, and the screen shows how many leads are ready and why any were skipped.
- **Adds the source to notification emails**, so the business owner sees "Channel: Google Ads · Campaign: Spring Sale · Keyword: roof repair" right under the lead. Auto-replies to visitors are left untouched.
- **Fills your own form-builder fields** if you want the values in the form plugin's entries too: give a hidden field the CSS class `lsc-gclid`, `lsc-utm_campaign`, `lsc-first-landing_page` and so on.

### Supported form plugins

| Plugin | Lead log | Email |
|---|---|---|
| Contact Form 7 | ✅ tested end to end | ✅ auto-added |
| Gravity Forms | ✅ | ✅ auto-added (admin notifications only) |
| WPForms | ✅ | add the `{lead_source}` smart tag |
| Elementor Pro forms | ✅ | (lead log only) |
| Any custom form | `do_action( 'lsc_capture', 'my-form', $id, $name, $values );` | — |

## How it works

```
Visitor lands from an ad ──► assets/lsc.js reads click IDs + UTMs ──► cookie: { first touch, last touch }
                                                                          │
Visitor submits any form  ◄── hidden fields lsc_first / lsc_last ◄────────┘
        │
        ▼
Form plugin hook (CF7 / Gravity / WPForms / Elementor)
        │
        ├─► LSC_Attribution: clean + classify channel
        ├─► LSC_Store: save row to wp_lsc_leads
        └─► notification email gets a "Lead source" block
```

- `assets/lsc.js`: browser script with no dependencies (about 6 KB unminified). It ignores internal page views and direct visits, so a returning visitor's ad source is not wiped out.
- `includes/class-lsc-attribution.php`: sanitizing and channel rules. It uses no WordPress calls, so it can be unit tested on its own.
- `includes/class-lsc-store.php`: custom table, queries, CSV flattening.
- `includes/class-lsc-integrations.php`: form plugin hooks.
- `includes/class-lsc-google-ads.php`: builds the Google Ads upload files (email normalization and hashing, upload windows, click ID validation). It uses no WordPress calls, so it can be unit tested on its own.
- `includes/class-lsc-admin.php`: admin screen, settings and CSV export (nonce-checked, admins only, protected against spreadsheet formula injection).

## Privacy

The plugin sets one first-party cookie (`lsc_touch`) holding marketing parameters only. Turn on **Wait for consent** in settings and call `LSC.consent()` from your cookie banner. Until then nothing is stored in the browser, but a form sent on the landing page still carries its source.

## Development

```bash
npm install
npm test   # JS unit tests, browser behavior tests (jsdom), PHP attribution and Google Ads export tests
```

Tested end to end in headless Chrome on WordPress with PHP 8.3 and Contact Form 7: a Google Ads click that browses to another page before converting, a direct visit, an organic Bing visitor who returns days later through a Microsoft Ads click (first touch and last touch kept separately), and a Facebook share. Also tested with an HTML and spreadsheet-formula injection attempt.

## Roadmap

- [x] Google Ads offline conversion export (enhanced conversions for leads + GCLID)
- [ ] Direct upload through the Google Ads Data Manager API, plus lead-quality stages (qualified, sold) with values
- [ ] Weekly email summary: leads by channel and campaign
- [ ] Pro: multi-site dashboard for agencies, CRM push (HubSpot, Zapier webhook)
- [ ] Live testing of the Gravity Forms, WPForms and Elementor integrations

## License

GPL-2.0-or-later
