---
name: blazing-sun-dev
description: House rules and patterns for all Blazing Sun code — the theme (PHP backend, wp-admin pages, public frontend, Gutenberg blocks, translations) and the bs-* plugins. Load before writing, changing or reviewing any PHP, TypeScript/JavaScript, SCSS, block or .po file in wp-content/themes/blazing-sun or wp-content/plugins/bs-*.
---

# Blazing Sun development

One set of patterns for the theme and every `bs-*` plugin. Before adding anything, find the nearest existing example and copy its shape; a new pattern needs a reason.

## 1. Standards (never negotiable)

- PHP: WordPress Coding Standards + WordPress VIP, enforced by PHP_CodeSniffer from the **project root**: `./vendor/bin/phpcs <paths>` (ruleset `phpcs.xml.dist`: WordPress-Core, WordPress-Extra, WordPress-VIP-Go, WordPressVIPMinimum, PHPCompatibilityWP). The count for code you touch must be zero. `./vendor/bin/phpcbf` fixes formatting. A `phpcs:ignore` needs the sniff name and a reason after `--`.
- Tool versions: keep `squizlabs/php_codesniffer`, `wp-coding-standards/wpcs` and `automattic/vipwpcs` on the newest versions that install together (`composer outdated`, then `composer update <packages> -W`). PHP_CodeSniffer 4 is used only once VIP's ruleset supports it.
- `declare(strict_types=1);` in new PHP files, typed parameters and returns, `final` classes unless a test must extend them.
- Security on every change: sanitise input at the boundary (`sanitize_key`, `absint`, `sanitize_text_field`, allow-lists), escape at output for its context (`esc_html`, `esc_attr`, `esc_url`, `wp_kses`), capability check + nonce on every state change, `$wpdb->prepare()` for every query, never build an interpreted string (SQL, shortcode, HTML) from input.
- Never swallow an error: log the cause, then degrade.
- Prefix everything shared: `bs_` (functions, options, meta — `_bs_` when hidden, AJAX actions `bs_admin_*`), `bs-` (CSS classes, ids, handles), `--bs-` / `$bs-`, `data-bs-*`, `bs` + CamelCase JS globals. Text domain: `blazing-sun` in the theme, the plugin slug in a plugin.
- Tests first. PHP tests run offline against stubs (`tests/bootstrap-wp-stubs.php` in the theme, `tests/php/bootstrap.php` in a plugin); JS tests are Vitest + jsdom. Then check the real thing in a browser.
- Never `git push`. Commit only when asked.

## 2. Theme backend (`wp-content/themes/blazing-sun/includes`, namespace `BlazingSun\`)

- A feature is a folder: `includes/<Feature>/` with a settings/value class, services, and one `<Feature>Subscriber implements HookSubscriberInterface` that lists its hooks in `get_subscribed_hooks()`. Register the subscriber in `includes/Container/Definitions/hooks.php` and update the binding count in `tests/foundation/Container/Container{Factory,Functions}Test.php`. Reference: `includes/Gdpr/`, `includes/Email/`.
- Dependencies arrive through the constructor (PHP-DI autowiring); no `new` of services inside methods you want to test.
- REST: one class per endpoint in `includes/RestApi/Endpoints/`, registered in a `*RestController`; real `permission_callback`; idempotent reads get `#[CacheableResponse]`.
- Data: custom tables through `$wpdb` with the `bs_` table prefix; schema changes as a migration file in `migrations/{tables,data,seeds}/`.
- A cookie the theme sets must be listed in `GdprSettings::services()` and gated with `GdprSettings::allows()`. An email the theme sends needs an entry in `EmailTemplates::events()`.

## 3. wp-admin pages of the theme

- A page is a key in `AdminMenuSubscriber::SUBMENUS`, a partial in `template-admin/partials/`, and its own bundle `assets/admin-<page>/vite` (copy `assets/admin-gdpr/vite`; SCSS starts with `@use "base";`).
- Use the shared building blocks from `assets/_admin-shared/scss` (`.bs-admin-section`, `.bs-seo-tabs`, `.bs-seo-field`, `.bs-seo-form__input`, `.bs-seo-toggle`, `.bs-seo-form__actions`, `.bs-admin-notice`). The full table is in `.claude/agents/bs-design.md`.
- A WordPress-owned screen (a post type list, the block editor) keeps WordPress' markup and behaviour and is only dressed with CSS scoped to its body class — see `assets/admin-email/vite/src/scss/_templates.scss`.
- Saving: a plain form to `admin-post.php` (controller with capability + `check_admin_referer`, then redirect) or an `bs_admin_*` AJAX action through `@admin-shared/AjaxClient.ts`.

## 4. Public frontend

- Markup in `template-parts/`, behaviour in vanilla TypeScript classes under `assets/frontend*/vite/src/js`, styles in SCSS partials using the spacing/breakpoint variables and the Customizer's `--bs-*` custom properties with fallbacks. Mobile first, semantic HTML, keyboard and screen-reader usable, no dependencies for a few lines of code.
- Pages may be served from the static HTML cache: output must be the same for every anonymous visitor; anything per-visitor is done in JavaScript from a cookie or a REST call.
- After changing TS/SCSS run, in that bundle's `vite` folder: `npx eslint src --max-warnings=0`, `npx tsc --noEmit`, `npx prettier --check "src/**/*.{ts,scss}"`, `npm test` (where tests exist), `npm run build`.

## 5. Gutenberg blocks (theme and plugins)

- `includes/Blocks/<slug>/` with `block.json` (title starts with `BS `, category `blazing-sun`), `render.php` (always server-rendered), `editor.js` written with `wp.element` — no build step. Frontend behaviour: Interactivity API as `viewScriptModule`, never `viewScript`. `tests/foundation/Blocks/BlockMetadataTest.php` enforces this.
- Rendering logic longer than a few lines lives in a class that `render.php` calls, so it can be unit-tested (`Email\EmailBlockRenderer`).
- A block for one post type only is registered in the editor only for that post type and limited with `allowed_block_types_all` (email blocks).

## 6. Plugins (`wp-content/plugins/bs-*`)

Same layering in every plugin; `bs-read-page` is the reference.

```
bs-<name>.php          plugin header, constants, requires bootstrap.php
bootstrap.php          builds services, registers controllers
src/Controller/        hooks, capability + nonce checks, loads a template; no business logic
src/Service/           business logic; no hooks, no superglobals
src/Model/             one class per table: getter/setter per column, does the DB reads and writes
src/Database/          Migrator running data/<table>.sql and data/seed.sql on activation
templates/admin|public plain PHP templates, escaped at output
assets/js/<area>/      bootstrap.js that loads the classes in classes/ (OOP, ES modules)
data/                  SQL files
tests/php, tests/js    PHPUnit (run with ../../themes/blazing-sun/vendor/bin/phpunit) and Vitest
uninstall.php          drops tables, deletes options, unschedules cron
```

A new plugin adds its text domain to the `WordPress.WP.I18n` list in the root `phpcs.xml.dist`.

### Add-ons: where a plugin's admin page goes

Every `bs-*` plugin with an admin page is an **add-on** of the theme. It does not get its own top-level menu and does not go under Settings.

- The page is reached through **Blazing Sun Theme → Add-ons** (`admin.php?page=bs-addons`), which lists the active add-ons (now: BS A/B/X Tests, BS Mega Menu, BS Read Page, BS AI Summary, BS Theme Cleanup, BS Authors, BS Media Cleanup, BS Related Pages, BS Exit Popup). The theme builds that list itself in `AdminMenuSubscriber::collect_addons()`: every page a plugin adds to the `blazing-sun-settings` menu is taken out of the menu and shown on the Add-ons page (`template-admin/partials/addons.php`). Nothing is registered in the theme for a new add-on.
- In the plugin's controller: hook `admin_menu` at priority **20** (the theme's menu exists by then) and add the page with `add_submenu_page()`; parent is `blazing-sun-settings` when `isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] )`, otherwise `tools.php` so the plugin still works without the theme. Keep the returned hook suffix in a property and compare against it in `admin_enqueue_scripts` — never hard-code `toplevel_page_…` / `settings_page_…`.
- Link to the page with `menu_page_url( '<slug>', false )` or `admin.php?page=<slug>`, never `options-general.php?page=…`.
- Look: the template is `<div class="wrap bs-admin-page">` + `.bs-admin-header` + `.bs-admin-section` cards, styled by `assets/css/bs-admin.css` (style handle `bs-plugin-admin`). The same file ships in every plugin — change all copies together. Pages are full width: no `max-width` on `.bs-admin-page`, in plugins or in the theme. `bs-read-page/templates/admin/settings.php` is the reference for a Settings API form.

## 7. Translations

- Every user-facing string goes through `__()`, `esc_html__()`, `esc_html_e()`, `esc_attr__()`, `_n()`, `_x()` with a literal text domain. Placeholders need a `/* translators: */` comment on the line above. No string concatenation around translated fragments; no variables as msgid.
- Files live in `wp-content/themes/blazing-sun/languages/`: `blazing-sun.pot` (all strings) and one `<locale>.po` + `<locale>.mo` per language (de_DE, en_US, es_ES, fr_FR, it_IT, nb_NO, sr_RS, sv_SE).
- After adding or changing strings run `languages/update.sh` from the theme folder. It re-extracts the POT with WP-CLI, merges it into every `.po` (existing translations are kept, new strings arrive empty) and compiles the `.mo` files.
- When translating: keep every placeholder (`%s`, `%1$s`, `%d`, `{code}`) and every HTML tag exactly; translate meaning, not word order; plural entries need every plural form of the language; write for a site owner, not a developer; leave product names (Blazing Sun, WordPress, Google Consent Mode) as they are. `languages/check.py <locale>.po` lists translations whose placeholders or tags do not match.
- Block-editor script strings use `wp_set_script_translations()` with the JSON files `languages/blazing-sun-<locale>-<handle>.json`.

## 8. Before saying it is done

1. PHPCS zero for what you touched (project root).
2. PHPUnit: `vendor/bin/phpunit` in the theme, or the plugin command above.
3. JS lint, type-check, tests, build for each bundle you touched.
4. Open the page in a browser at desktop and phone width; compare with a neighbouring page.
5. `languages/update.sh` when strings changed.
6. Update `CLAUDE.md` when you add a feature folder, a bundle, a block or a convention.
7. Report what you did not check.
