=== Formline ===
Contributors: fbplugin
Tags: contact form, form builder, forms, survey, newsletter
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Forms that look like part of your site: they use your theme's fonts. Unlimited forms and entries, auto-replies and spam protection, free.

== Description ==

Most form plugins drop a generic box onto your page, and then you fix it with CSS. Formline starts from your theme instead: the editor shows your form with your site's fonts and sizes, so what you build is what visitors see. Add it to any page with a block or a shortcode.

= Build =

* **Drag-and-drop builder** with a live preview on desktop, tablet and phone sizes, undo, and keyboard shortcuts.
* **Fields**: text, paragraph, email, number, phone, dropdown, multiple choice, checkboxes, date and hidden fields, plus headings, images, dividers and HTML blocks for layout. Put two or three fields side by side.
* **Templates** for contact, newsletter and feedback forms.
* **Style presets** that follow your theme's fonts, with your brand color and corner radius.
* **Own page** for each form at `/form/your-form/`, handy for links in emails and social posts.

= Collect =

* **Fast front end.** Forms are rendered by PHP; the script that sends them is about 3 KB. No React on your pages, and forms still work with JavaScript turned off.
* **Works with page caching.** Spam protection doesn't rely on nonces: a hidden honeypot, a signed time trap and a per-visitor rate limit stop bots on cached pages too. Cloudflare Turnstile or reCAPTCHA v3 are optional.
* **Email notifications** with smart tags such as `{field:email}` and `{all_fields}`: an alert to your team and an auto-reply to the person who answered, each with its own text and a test email button.
* **Confirmations**: show a message or send people to another page.
* **Accessible**: real labels, error messages tied to their fields, and keyboard-friendly controls.

= Keep =

* **Your data stays in your database.** Search, star, mark as read or spam, print, and export to CSV. No limits on forms or entries.
* **Privacy tools**: automatic deletion after a number of days, IP addresses stored only as a hash (or not at all), and integration with WordPress' personal data export and erasure.

= Formline Pro =

Formline Pro is an optional paid upgrade, bought from inside the plugin (**Formline › Upgrade**). Every Pro plan includes every Pro feature; plans differ only in the number of sites:

* **Conversational forms**: one question per screen, with a welcome screen, several endings, jump logic and an image or video per question.
* **Conditional logic**, **multi-step forms**, **file uploads** and **calculations**.
* **Stripe payments**, with no extra fee on top of Stripe's.
* **Integrations**: webhooks, Mailchimp and Google Sheets.
* **Full style editor**: bundled fonts, background and heading colors, labels inside the fields, split and background-image layouts, and more templates.
* **More than two notifications**, emails sent only when an answer matches, ratings and NPS fields.

The free plugin is complete on its own and never stops working.

== Installation ==

1. Install and activate the plugin.
2. Go to **Formline › All forms** and click **New form**.
3. Pick a template or start blank, add fields, turn on **Accept submissions** in **Settings** and click **Update**.
4. Add the **Form** block to a page, or paste the shortcode `[formline id="123"]`.

== Frequently Asked Questions ==

= Does it work with caching plugins? =

Yes. The form HTML is the same for every visitor and submissions don't need a nonce, so cached pages keep working.

= Is there a limit on forms or entries? =

No. Create as many forms as you like and keep as many entries as your database holds.

= Where are entries stored? =

In two tables in your WordPress database (`{prefix}formline_entries` and `{prefix}formline_entry_values`). They stay there if you deactivate or delete the plugin, unless you turn on **Formline › Settings › Advanced › Delete all forms and entries when the plugin is deleted**.

= My notifications don't arrive =

WordPress sends email with your host's mail function, which many hosts block or route to spam. Use **Formline › Settings › Email › Send a test email**, and if it fails install an SMTP plugin.

= Will the form look like the rest of my site? =

Yes. Forms use your theme's fonts by default, and the builder previews them with your theme's sizes. Pick a preset and your brand color in the **Style** tab.

= What's the difference between the free plugin and Pro? =

The free plugin covers everyday forms with no limits. Pro adds conversational forms, conditional logic, multi-step forms, uploads, calculations, payments, integrations and the full style editor. See **Formline Pro** above.

== Screenshots ==

1. The drag-and-drop builder: click a field to edit it in the panel on the right.
2. A contact form on a page, using the theme's fonts.
3. Start from a template or a blank form.
4. Style presets, brand color and corner radius.
5. Entries: search, star, read and export your submissions.
6. Email notifications with smart tags and a test email button.
7. The Form block in the editor.

== External services ==

The plugin connects to third-party services only in the cases below.

**Cloudflare Turnstile** (optional human check). When a form uses Turnstile, visitors' browsers load a script from challenges.cloudflare.com, and when the form is sent your server sends the challenge token and the visitor's IP address to `https://challenges.cloudflare.com/turnstile/v0/siteverify` to confirm it. Terms: https://www.cloudflare.com/website-terms/ · Privacy: https://www.cloudflare.com/privacypolicy/

**Google reCAPTCHA v3** (optional human check). When a form uses reCAPTCHA, visitors' browsers load a script from www.google.com, and when the form is sent your server sends the token and the visitor's IP address to `https://www.google.com/recaptcha/api/siteverify`. Terms: https://policies.google.com/terms · Privacy: https://policies.google.com/privacy

**Freemius** (licensing, upgrades and optional usage data). The plugin includes the Freemius SDK. After activation it asks whether you want to share basic, non-sensitive data (such as your site's URL, WordPress and PHP versions, the plugin's version and your admin email) to help improve Formline; nothing is sent unless you opt in, and you can opt out at any time from **Formline › Account**. When you open **Formline › Upgrade**, buy, or activate a license, the plugin talks to Freemius' API (api.freemius.com) and checkout (checkout.freemius.com). Terms: https://freemius.com/terms/ · Privacy: https://freemius.com/privacy/

No other data leaves your site. Fonts and images used by the admin and the templates are bundled with the plugin.

== Source code ==

The admin app and the block are built from the unminified sources in `admin/src` and `blocks/form/src` with `npm install && npm run build`.

== Changelog ==

= 0.1.0 =
* First release.
