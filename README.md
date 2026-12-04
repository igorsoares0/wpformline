# Formline

Lightweight, cache-friendly WordPress forms with a drag-and-drop builder.
Slug and text domain `formline`; PHP namespace `Formline\`; prefix `formline_`; shortcode `[formline id=""]`.

- Spec: [`docs/sdd/Form Builder Plugin — SDD.md`](docs/sdd/Form%20Builder%20Plugin%20—%20SDD.md)
- Admin UI design handoff: [`docs/form-builder-design/`](docs/form-builder-design/README.md)

**Status:** phase 3 (free release) done.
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
composer lint        # PHPCS: WordPress-Extra + PHP 7.4 compatibility
npm run lint:js      # ESLint (WordPress config)

# Plugin Check (installed in the dev site), skipping files that don't ship:
npm run cli -- wp plugin check formline --exclude-directories=node_modules,vendor,tests,docs,dev \
  --exclude-files=.wp-env.json,.gitignore,.distignore,composer.json,composer.lock,package.json,package-lock.json,phpcs.xml.dist,phpunit.xml.dist,eslint.config.cjs
```

In the dev site, emails are not sent: `dev/mu-plugins/formline-dev-mail-log.php` (mapped by
`.wp-env.json`) appends them to `wp-content/formline-mail.log`. Read it with
`npm run cli -- tail -n 5 /var/www/html/wp-content/formline-mail.log`.

```sh
# Release zip: build first, then
npm run build && npx wp-scripts plugin-zip
```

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

Submit responses: `200 {type: "message", html}` or `{type: "redirect", url}`, `422 {errors: {field_id: message}}`,
`404` for missing/inactive forms. Spam gets the same `200` as a real submission.

## Public hooks

`formline_register_field_types`, `formline_form_schema`, `formline_render_field_{type}`, `formline_validate_submission`, `formline_is_spam`,
`formline_before_save_entry`, `formline_entry_created`, `formline_confirmation`, `formline_smart_tags`, plus
`formline_sanitize_schema`, `formline_submission_fields`, `formline_client_ip`, `formline_use_db_transactions`,
`formline_notification_args`, `formline_send_notifications_async`, `formline_max_notifications`, `formline_export_row`,
`formline_export_exit`, `formline_style_presets`, `formline_form_templates`, `formline_before_delete_entries` and
`formline_form_page_base_changed`.
Front-end DOM events on the `<form>`: `formline:submit` (cancelable), `formline:success`, `formline:error`.
