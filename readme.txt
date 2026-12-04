=== Formline ===
Contributors: fbplugin
Tags: form, contact form, form builder, survey, newsletter
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight, cache-friendly forms with a drag-and-drop builder. Entries and CSV export are always free.

== Description ==

Build contact forms, sign-ups and surveys in a full-screen drag-and-drop builder, then embed them with a block or a shortcode.

* **Fast front end.** Forms are rendered by PHP; the script that sends them is about 3 KB. No React on your pages.
* **Works with page caching.** Spam protection doesn't rely on nonces: a hidden honeypot, a signed time trap and a per-visitor rate limit stop bots on cached pages too. Cloudflare Turnstile or reCAPTCHA v3 are optional.
* **Your data is yours.** Every entry is stored in your database. Search, star, mark as spam, and export to CSV, on every plan.
* **Email notifications** with smart tags such as `{field:email}` and `{all_fields}`.
* **Confirmations**: show a message or send people to another page.
* **Style presets** that follow your theme's fonts, with your brand color and corner radius.
* **Templates** for contact, newsletter and feedback forms.
* **Own page** for each form at `/form/your-form/`, handy for links in emails and social posts.
* **Privacy tools**: automatic deletion after a number of days, IP addresses stored only as a hash (or not at all), and integration with WordPress' personal data export and erasure.

== Installation ==

1. Install and activate the plugin.
2. Go to **Forms › All forms** and click **New form**.
3. Pick a template or start blank, add fields, turn on **Accept submissions** in Settings and click **Update**.
4. Add the **Form** block to a page, or paste the shortcode `[formline id="123"]`.

== Frequently Asked Questions ==

= Does it work with caching plugins? =

Yes. The form HTML is the same for every visitor and submissions don't need a nonce.

= Where are entries stored? =

In two tables in your WordPress database (`{prefix}formline_entries` and `{prefix}formline_entry_values`). They stay there if you deactivate or delete the plugin, unless you turn on **Settings › Advanced › Delete all forms and entries when the plugin is deleted**.

= My notifications don't arrive =

WordPress sends email with your host's mail function, which many hosts block or route to spam. Use **Settings › Email › Send a test email**, and if it fails install an SMTP plugin.

== External services ==

The plugin connects to third-party services only when you turn them on.

**Cloudflare Turnstile** (optional human check). When a form uses Turnstile, visitors' browsers load a script from challenges.cloudflare.com, and when the form is sent your server sends the challenge token and the visitor's IP address to `https://challenges.cloudflare.com/turnstile/v0/siteverify` to confirm it. Terms: https://www.cloudflare.com/website-terms/ · Privacy: https://www.cloudflare.com/privacypolicy/

**Google reCAPTCHA v3** (optional human check). When a form uses reCAPTCHA, visitors' browsers load a script from www.google.com, and when the form is sent your server sends the token and the visitor's IP address to `https://www.google.com/recaptcha/api/siteverify`. Terms: https://policies.google.com/terms · Privacy: https://policies.google.com/privacy

No other data leaves your site. Fonts and images used by the admin and the templates are bundled with the plugin.

== Source code ==

The admin app and the block are built from the unminified sources in `admin/src` and `blocks/form/src` with `npm install && npm run build`.

== Changelog ==

= 0.1.0 =
* First release.
