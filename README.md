# Formline

Lightweight, cache-friendly WordPress forms with a drag-and-drop builder.
Slug and text domain `formline`; PHP namespace `Formline\`; prefix `formline_`; shortcode `[formline id=""]`.

- Spec: [`docs/sdd/Form Builder Plugin — SDD.md`](docs/sdd/Form%20Builder%20Plugin%20—%20SDD.md)
- Admin UI design handoff: [`docs/form-builder-design/`](docs/form-builder-design/README.md)

**Status:** phase 4 (Pro, first wave) done; the free release (phases 1–3) is ready for wordpress.org.
- Phase 1: CPT, entry tables, schema v1, field registry, PHP renderer, public submit endpoint
  with antispam, admin forms REST API and WP-CLI.
- Phase 2: wp-admin "Formline" screen and a full-screen React builder (`admin/src/`): live preview,
  drag and drop (@dnd-kit), field picker (`/`), properties panel, undo, save via REST, and
  form settings (submit label, confirmation, active/inactive).
- Phase 3: email notifications, entries screen (filters, search, bulk actions, CSV export),
  global settings (spam, Turnstile/reCAPTCHA, email, privacy), personal data export/erase and
  retention clean-up, style presets and the Style tab, heading and image blocks, templates,
  stand-alone form page (`/form/{slug}/`), the `formline/form` Gutenberg block, `uninstall.php`
  and `readme.txt`.

**Before submitting to wordpress.org:** add your wordpress.org username to `Contributors` in
`readme.txt`, prepare the directory assets (icon, banner, screenshots) and run a real page-cache test.

## Formline Pro

One codebase, two builds (Freemius). Everything Pro lives in paths containing `__premium_only`,
which the Freemius deployment strips from the wordpress.org build:

- `includes/Pro__premium_only/` — PHP modules (namespace `Formline\Pro\`): conditional logic,
  more than two notifications and conditional ones (free has a team alert plus an auto-reply), multi-step (`page_break`), file uploads (protected folder +
  authenticated download), visual fields (option cards, toggle, `rating`, `nps`, input icons) and the
  full style editor (Pro presets, split and background layouts). Second wave: calculated fields
  (`calculation`, safe formula parser shared by PHP and JS), Stripe payments (`payment`), webhooks,
  Mailchimp and Google Sheets integrations with retries, and conversational mode.
- `assets/js/conversational__premium_only.js` + `.css` — conversational mode, loaded only for forms in
  that mode. The classic form stays underneath for visitors without JavaScript.
- `assets/js/form-pro__premium_only.js`, `assets/css/form-pro__premium_only.css` — front end, loaded
  only on pages whose forms use a Pro feature.
- `admin/pro__premium_only/src/` → `build/pro__premium_only/` — builder UI, plugged into the admin
  app's extension points (`@wordpress/hooks`, see `admin/src/extensions.js`).

Pro only uses the plugin's public hooks. Without a license (or without the Pro code) the plugin is
exactly the free one: Pro options show a "PRO" label and an upgrade dialog, and the server drops
Pro-only settings.

Freemius: set `FORMLINE_FS_ID` and `FORMLINE_FS_PUBLIC_KEY` (see `includes/freemius.php`); until then
the SDK isn't started. In wp-env's development site `FORMLINE_DEV_PRO` unlocks Pro without a license;
switch it off to see the free experience:

```sh
npm run cli -- wp config set FORMLINE_DEV_PRO false --raw   # free
npm run cli -- wp config set FORMLINE_DEV_PRO true --raw    # Pro
```

### Style pack

The Pro style editor adds: a form background color (it fills split layouts too), heading and
field-text colors, eight bundled fonts for text and headings (Inter, DM Sans, Space Grotesk,
Josefin Sans, Oswald, Fraunces, Playfair Display, Cormorant Garamond) or any font the theme loads,
heading size/weight/capitals, labels inside the fields (they stay for screen readers), centered
layouts, pill buttons and button position, and a margin around split images. Image blocks can be
square or circular (free).

Fonts are variable `woff2` files under `assets/fonts__premium_only/` (SIL Open Font License 1.1,
license next to each font). They're served from the plugin, never from Google, and only the fonts a
form uses are loaded. Four lead-capture templates (free guide, warm plan, discount split, newsletter
split) use them, with original SVG illustrations in `assets/templates/images/`; `{assets}` in a
template's JSON points at the plugin's `assets` folder.

### Conversational mode

Settings › Conversational switches a form to one question per screen, with an optional welcome
screen and one or more endings (title, text, optional redirect; `{field:name}` works). Each question
can have media (image or YouTube/Vimeo; layouts above, left, right, behind; splits stack on phones)
and jump rules (“if … go to” a later question or an ending, checked top to bottom, forward only).
In the builder, conversational forms get their own canvas: a column of screens (welcome, numbered
questions with a ↳ on those that jump, endings) and a stage that draws the selected screen at a real
screen size (1280×800, or 390×780 for phones) and scales it to fit, using the site's stylesheets and
typography. Welcome and endings are edited in the right-hand panel; "List" switches back to the classic
canvas for drag and drop. The conversational CSS sizes itself on the stage (container queries), so
narrow embeds stack like phones.

The template library has a "Conversational" category: a blank conversational form plus four
ready-made ones (client onboarding, NPS feedback, event RSVP, plan finder quiz) that show off welcome
screens, media layouts, jumps and multiple endings. In the free plan, Pro templates open the upgrade
dialog instead of being created.
Keyboard: Enter continues, Shift+Enter makes a new line in long text, A–Z picks options, digits pick
ratings/NPS, ↑/↓ move between questions. The server replays the jumps with the answers it gets, so
questions off the visitor's path are neither validated nor stored, and the ending is chosen there.

### Integrations and payments

Global keys live in Formline › Settings › Integrations & payments (stored server-side, never sent
back to the browser). Each form adds its own integrations in Settings › Integrations: webhook
(JSON, optional `X-Formline-Signature: sha256=<hmac>`), Mailchimp (audience + tags) and Google Sheets
(service account JSON; share the sheet with the account's email). Deliveries run after the response,
retry on 429/5xx/network errors (1 min, 10 min, 1 h) and show up on each entry.

Stripe (Checkout): use **test keys** (`pk_test_…`/`sk_test_…`) while developing, never live keys.
Add a webhook endpoint in the Stripe dashboard pointing to the URL shown in the settings
(`/wp-json/formline/v1/stripe/webhook`), with the events `checkout.session.completed`,
`checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed` and
`checkout.session.expired`, and paste its signing secret (`whsec_…`). The amount is always computed
on the server; notifications and integrations wait until the payment is confirmed.

## Requirements

Docker, Node 20+, PHP 7.4+ and Composer on the host (for linting).

## Development

```sh
composer install
npm install
npm run build                # admin app → build/admin (or `npm start` to watch)
npm run env:start            # WordPress at http://localhost:8888 (admin / password)
                             # Formline menu: /wp-admin/admin.php?page=formline-forms

# Create a form from JSON and embed it on a page
npm run cli -- wp formline form import dev/forms/contact.json --title=Contact --status=publish
npm run cli -- wp post create --post_type=page --post_status=publish --post_title=Contact \
  --post_content='[formline id="<ID>"]'

npm run cli -- wp formline form list
npm run cli -- wp formline form export <ID>
```

## Tests and linting

```sh
npm run test:php     # PHPUnit integration tests inside wp-env
npm run test:js      # Vitest: schema helpers and builder reducer
npm run test:e2e     # Playwright smoke test against the dev site (needs env:start + build)
npm run test:e2e:pro # Pro smoke test (conditions, steps, rating, uploads, notifications, style)
npm run test:e2e:conversational # conversational mode: keyboard, recall, jumps, endings, builder
composer lint        # PHPCS: WordPress-Extra + PHP 7.4 compatibility
npm run lint:js      # ESLint (WordPress config)

# Plugin Check (installed in the dev site), skipping files that don't ship:
npm run cli -- wp plugin check formline --exclude-directories=node_modules,vendor,tests,docs,dev,freemius \
  --exclude-files=.wp-env.json,.gitignore,.distignore,composer.json,composer.lock,package.json,package-lock.json,phpcs.xml.dist,phpunit.xml.dist,eslint.config.cjs
```

In the dev site, emails are not sent: `dev/mu-plugins/formline-dev-mail-log.php` (mapped by
`.wp-env.json`) appends them to `wp-content/formline-mail.log`. Read it with
`npm run cli -- tail -n 5 /var/www/html/wp-content/formline-mail.log`.

```sh
# Release zips (dist/, git-ignored): builds, then packs only package.json "files"
npm run release
#   dist/formline-pro-<version>.zip           → upload to Freemius ("Deploy a paid version");
#                                                Freemius generates the wordpress.org free version
#   dist/formline-free-preview-<version>.zip  → local stand-in for that free version (premium paths
#                                                removed); for Plugin Check only, never shipped
npm run cli -- wp plugin check /var/www/html/wp-content/plugins/formline/dist/free/formline
```

Plugin Check on the free build reports nothing in Formline's own code; every finding is in the bundled
Freemius SDK (third-party, accepted on wordpress.org).

## Brand assets

`.wordpress-org/` holds the plugin directory assets (icon 128/256 + SVG, banner 772×250 and
1544×500). They go to the SVN `assets/` folder, not into the plugin zip. Sources: `.wordpress-org/icon.svg`
and `dev/brand/banner.html`; re-render every PNG (plus the Freemius icon in
`freemius/assets/img/formline.png`) with `node dev/brand/render.mjs`. Screenshots (`.wordpress-org/screenshot-N.png`,
captions in `readme.txt`) come from `node dev/brand/screenshots.mjs`: it seeds a demo form with entries
(`dev/brand/seed.php`), captures the free plan with other plugins' UI hidden, then removes the demo data. The admin menu icon is the same
"F" as a monochrome SVG (`AdminPage::MENU_ICON`).

## REST API (`/wp-json/formline/v1`)

| Method | Route | Access |
| --- | --- | --- |
| POST | `/submit/{form_id}` | public (no nonce; honeypot + signed time-trap + rate limit) |
| GET, POST | `/forms` | `formline_manage_forms` |
| GET | `/entries?form_id=&view=&search=&page=` | `formline_manage_forms` |
| GET, PATCH, DELETE | `/entries/{id}` | `formline_manage_forms` |
| POST | `/entries/bulk` | `formline_manage_forms` |
| GET | `/entries/export?form_id=` (CSV) | `formline_manage_forms` |
| GET, PUT | `/settings` | `formline_manage_forms` |
| POST | `/notifications/test` | `formline_manage_forms` |
| GET | `/templates`, `/presets` | `formline_manage_forms` |
| GET, PUT, DELETE | `/forms/{id}` | `formline_manage_forms` |
| POST | `/forms/{id}/duplicate` | `formline_manage_forms` |
| GET, PUT | `/pro-settings` (Pro) | `formline_manage_forms` |
| GET | `/entries/{id}/deliveries`, POST `/entries/{id}/deliveries/{integration}/retry` (Pro) | `formline_manage_forms` |
| POST | `/integrations/test`, GET `/integrations/mailchimp/lists` (Pro) | `formline_manage_forms` |
| POST | `/stripe/webhook` (Pro) | public, Stripe signature verified |

Submit responses: `200 {type: "message", html}` or `{type: "redirect", url}`, `422 {errors: {field_id: message}}`,
`404` for missing/inactive forms. Spam gets the same `200` as a real submission.

## Public hooks

`formline_register_field_types`, `formline_form_schema`, `formline_render_field_{type}`, `formline_validate_submission`, `formline_is_spam`,
`formline_before_save_entry`, `formline_entry_created`, `formline_confirmation`, `formline_smart_tags`, plus
`formline_sanitize_schema`, `formline_submission_fields`, `formline_client_ip`, `formline_use_db_transactions`,
`formline_notification_args`, `formline_send_notifications_async`, `formline_max_notifications`, `formline_export_row`,
`formline_export_exit`, `formline_style_presets`, `formline_form_templates`, `formline_before_delete_entries` and
`formline_form_page_base_changed`; since the second Pro wave also `formline_status_notices`,
`formline_entry_response`, `formline_font_stack` and, from Pro, `formline_pro_deliver_now`, `formline_payment_completed`.
Front-end DOM events on the `<form>`: `formline:submit` (cancelable), `formline:success`, `formline:error`.
