# Thimbleform

Build **forms, quizzes and surveys** for WordPress that convert.

Not a Contact Form 7 clone — a focused product around:

**Forms · Quizzes · Surveys · Leads · Analytics**

**Path:** `wp-content/plugins/thimbleform/`  
**Main file:** `thimbleform.php`  
**Version:** 3.0.0  
**Source:** [github.com/NestForm/thimbleform-free](https://github.com/NestForm/thimbleform-free)

WordPress.org listing copy lives in `readme.txt`.

## Positioning

| Pillar | What users get |
|--------|----------------|
| **Lead forms** | Contact / quote / callback → Entries → Email → PDF |
| **Interactive forms** | Multi-step quizzes with scoring, bands, branching, shareable results |
| **Survey / feedback** | NPS, matrix, ranking, insights, and a summary of choices and text |

## Included features

* Unlimited forms, multi-step flows, and branch rules
* Quizzes and surveys: scoring, bands, timer, attempts, share
* Advanced fields, calculated fields, and repeaters
* HTML email designer, PDF, and automations
* Stripe payment fields and HubSpot contact sync
* Lead insights and conversion metrics
* Optional Recruiting module (Integrations toggle)

A legacy `thimbleform-pro` add-on can stay active until the site owner deactivates it. After that, this plugin loads the bundled modules. No license key is required.

## Features

- Multiple forms as CPT `thimbleform` (fields, messages, mail, settings in post meta)
- Admin builder: DnD, quick-add, **Undo**, **Preview** drawer, templates on empty Add New
- **Duplicate form** + starter templates
- Layout blocks: Heading, Image, HTML
- File upload: extensions, max MB, **max files** (multi) + entry previews
- Conditional show/hide fields
- Mail: CC/BCC, autoreply, **extra conditional notification**
- Time-trap spam + optional Akismet
- Entries: CSV export, print view, status (New / Read / Spam)
- Response summary (KPIs, most chosen / skipped, field cards)
- Captcha via **Forms → Integrations** (reCAPTCHA v2/v3)
- Plugin Settings: email defaults, entry date format, uninstall cleanup, admin theme
- Form JSON import / export; import from Contact Form 7 and WPForms
- Message packs EN/RU, a11y on steps/errors
- Hooks: `thimbleform_loaded`, `thimbleform_submitted`, `thimbleform_mail_sent`, `thimbleform_webhook_payload`, …

## Validation (built-in)

| Check | Where |
|-------|--------|
| Required | server + light HTML5 hints |
| Email / phone / URL / number / date / time | server (+ front hints) |
| Select must match options | server |
| Length caps (text 500 / textarea 10k) | server |
| Nonce + honeypot + rate limit | server |

## Release zip

From the plugin root:

```bash
python bin/build-release.py
```

Uses `.distignore` (Dompdf ships in `/vendor/`; Freemius and dev tooling stay out). `README.md` is excluded from the zip; `readme.txt` ships to WordPress.org.
