# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Blazing Sun WordPress Theme (`blazing-sun`) — a production WordPress theme with PHP 8.6+, vanilla ES6 frontend, JWT auth, multilingual support, fuzzy search, SEO, and Docker infrastructure.

**Theme path:** `wp-content/themes/blazing-sun`
**PHP namespace:** `BlazingSun\` — single root namespace, PSR-4 autoloaded from `includes/` (WordPress VIP convention). Sub-namespaces mirror the directory tree (e.g. `BlazingSun\Template\Blog` → `includes/Template/Blog.php`).
**Theme type:** a hybrid block theme — `templates/*.html` + `parts/` (block templates, used for pages and single posts) next to PHP templates that still win where more specific (homepage, blog, archive, search, 404, auth/profile, store `/shop/` pages); layout and sidebars must work in both (`Sidebar\LayoutRules`).
**PHP standards:** WordPress VIP (`automattic/vipwpcs` + `WordPressVIPMinimum`).

## Commands

All commands run from the theme directory (`wp-content/themes/blazing-sun`) unless noted.

### Docker (from project root)
```bash
docker compose up --build -d          # Start environment
docker compose down                   # Stop (keep data)
docker compose down -v                # Stop + delete data
docker compose logs -f wordpress      # Watch WordPress logs
```
Local URLs: `https://local.wordpress.com/` (site), `https://local.wordpress.com/wp-admin/` (admin: admin/admin), `https://local.wordpress.com/phpmyadmin/`

### PHP Tests (PHPUnit 10, 747 tests — all green)
```bash
vendor/bin/phpunit                         # All tests (747/747 passing)
vendor/bin/phpunit --testsuite auth        # Auth suite only
vendor/bin/phpunit --testsuite multilang   # Multilang suite
vendor/bin/phpunit --testsuite seo         # SEO suite
vendor/bin/phpunit --filter MetaTagsTest   # Single test class
```
Tests use WordPress stubs (`tests/bootstrap-wp-stubs.php`) for offline testing without a running WP instance. `tests/bootstrap.php` materializes a minimal `/tmp/wp-stub/wp-admin/includes/` tree so production code that does `require_once ABSPATH . 'wp-admin/...'` resolves cleanly (needed by `ProfileUploadAvatar` and the filesystem helpers).

### JavaScript Tests (Vitest 3, 122 tests)
```bash
cd assets/frontend/vite
npm test                                          # All tests
npm run test:watch                                # Watch mode
npx vitest run src/js/auth-page-flows.test.js     # Single file
```

### Test groups (repo root)
```bash
npm run test:groups -- auth,gdpr               # PHPUnit (theme + bs-* plugins) and vitest (each Vite build) of those groups
node scripts/test-groups.mjs all               # everything; --kind=php|vitest one kind; --list the groups
node scripts/test-groups.mjs --check           # fails when a test file is in no group (CI runs it)
```
Groups follow the features (auth, profile, gdpr, multilang, seo, design, performance, search, core, store, plugins) and
live in `tests/groups.json` (a file may be in several; a new test file must be added to one). Runner tests:
`node --test tests/ci/test-groups.test.mjs`. CI: `[test: auth,gdpr]` in the commit message (push) or PR title picks
groups (no flag = all, tags always all); a manual run takes "Test groups" (default `all`); each job runs only the selected files and skips its tests when none are selected.

### Frontend Builds (4 site Vite configs + 11 admin page bundles)
```bash
# Frontend (main site) — builds app.js, share.js, app.css
cd assets/frontend/vite && npm run build

# Admin pages — one bundle per page (admin-app.js, app.css), sharing assets/_admin-shared/
for d in assets/admin-*/vite; do (cd "$d" && npm run build); done

# Frontend Auth (login/register) — builds auth-app.js, auth-app.css
cd assets/frontend-auth/vite && npm run build

# Frontend Profile — builds profile-app.js, profile-app.css
cd assets/frontend-profile/vite && npm run build

# Customizer — builds preview/control JS + customizer.css
cd assets/customizer/vite && npm run build
```
Each Vite config outputs to `../js/` and `../css/` relative to its directory.

### Smoke test (running stack)
```bash
docker/smoke-test.sh                                                              # production: https://wordpress.blazingsun.space
BASE_URL=https://local.wordpress.com RESOLVE_IP=192.168.0.109 docker/smoke-test.sh  # local stack via the reverse proxy
```
Checks what unit tests cannot: nginx deny rules (debug.log, tests/, vendor/), http→https, captcha never returns its answer, long search input.

### Release and deploy (GitHub Actions, `.github/workflows/ci-cd.yml`)
```bash
git tag v1.2.3 && git push origin v1.2.3   # on master: tests → release check → bundle → deploy to wordpress.blazingsun.space
scripts/build-release.sh                   # the bundle, locally (release/)
tests/ci/check-release.test.sh             # tests of the release rules
```
Production is Hostinger shared hosting (PHP 8.5, Apache/LiteSpeed, no Docker). `scripts/deploy.sh` rsyncs only `themes/blazing-sun` and `plugins/bs-*`; the theme's `translations/` is edited live and only receives new files. The bundle ships the committed `assets/*/js|css` builds, so rebuild and commit them before tagging. A new development-only path must be added to `dev_only` in `scripts/build-release.sh`. Details: README.md → Deployment.

### PHP Linting (WordPress VIP)
```bash
vendor/bin/phpcs         # Check against WordPress-VIP-Go + WordPressVIPMinimum
vendor/bin/phpcbf        # Auto-fix what's safe
```
Tool versions are kept on the newest that install together (PHP_CodeSniffer 3.13.6, WPCS 3.4.1, VIPWPCS 3.1.0 as of 2026-12-07; PHP_CodeSniffer 4 waits for VIP support). Standards installed via composer dev deps: `automattic/vipwpcs`, `phpcompatibility/phpcompatibility-wp`, `dealerdirect/phpcodesniffer-composer-installer`. Ruleset is in `phpcs.xml.dist`.

## Architecture

### PHP Backend (`includes/`)

| Namespace | Purpose |
|-----------|---------|
| `Search\` | Site search on MySQL (default, shared hosting) or Elasticsearch (VPS). `SearchService`: engine choice, fallback to MySQL for 60 s after an Elasticsearch failure (logged once per 5 min), writes to MySQL always + Elasticsearch when chosen (failed writes queued in `bs_search_es_queue`, replayed by the `bs_search_es_retry` cron), chunked resumable rebuild. `Engine\SearchBackendInterface` with `MysqlBackend` (trigram tables `bs_search_index` / `bs_search_trigrams`; also supplies the result rows and the excluded flags) and `ElasticsearchBackend` (plain HTTP via `wp_remote_request`, no SDK; one index per site, per-language analyzer sub-fields). `SearchIndexer::build_document()` is the one place indexed text is made: `bs_translate()` resolved in the post's `bs_language`. `EngineSettings` (option `bs_search_engine`, env `WORDPRESS_SEARCH_BACKEND` / `WORDPRESS_ELASTICSEARCH_URL`, secrets never printed back), `SearchSubscriber` (save/delete/cron hooks), `SearchSettings` (admin AJAX). Local Elasticsearch: `docker compose --profile vps up -d` |
| `RestApi\` | JWT/cookie-authenticated REST endpoints, `GlobalThrottle` rate limiter |
| `Seo\` | Meta tags, breadcrumbs, Schema.org JSON-LD, sitemaps, redirects, llms.txt. `SchemaGraph` passes the page's graph nodes through the `bs_schema_graph` filter before printing (the `bs-authors` plugin adds the page's author and fact checker there) |
| `Multilang\` | URL-based language switching, CLDR plural rules, hreflang, translation service |
| `Customizer\` | Theme customizer panels, font manager, dynamic CSS, position controls |
| `Admin\` | Admin column filters for pages/posts/menus by language |
| `Optimization\` | Asset optimization (CSS/JS combining), WebP auto-conversion |
| `Cpt\` | Custom post types (contact forms, contact messages) |
| `Widgets\` | 4 custom widgets + language filter |
| `Template\` | OOP rendering classes: `Header`, `Footer`, `Blog`, `Homepage`, `Contact`, `Language`, `AuthForms`, `TemplateHooks`. Each ships a thin `functions-*.php` BC shim file (still required from `functions.php`) so existing template files can keep calling the global wrappers. |
| `Theme\` | Core `ThemeSettings` — general config, blog, SEO, email, JWT AJAX handlers |
| `Sidebar\` | Page layout: content, then left / right sidebar. `LayoutRules` (pure, tested) decides: page setting Show/Hide wins; else the side shows when on globally and the page type (`page`, `post`, `archive`, `search`, `404`, `shop`; cart/checkout/account and the "no asides" templates are `none`) is ticked, unless the page is Full width. Global settings: Customizer → BS Theme Settings → Sidebars (`LayoutSettings`, theme mods `bs_sidebar_{left,right}_{enabled,on_<type>,width}`, `bs_sidebar_sticky`). Global content: post type `bs_sidebar` (Appearance → Sidebars, admins only, any blocks; meta `_bs_sidebar_position` + `bs_language`, empty = all languages; `GlobalSidebars` picks visitor language → default language → all). Page settings (`SidebarMeta`, "Page layout" panel `Blocks/shared/sidebar-settings-panel.js`): `bs_layout_{left,right}` (''/show/hide), `bs_layout_{left,right}_content` (''/page = the page's `sidebar-content` block), `bs_layout_full_width`. Rendered by the `blazing-sun/sidebar` block in every block template (after `<main>`; its inner blocks are the template's default, e.g. the blog aside) and by `header.php`/`footer.php` for PHP templates; one CSS grid for `.bs-bt` and `.bs-ly` (`_sidebar.scss`, columns via `:has()`), widths from `LayoutCssBuilder`. `SidebarSubscriber` holds the hooks |
| `Services\` | JWT auth service |
| `Security\` | Hidden login: `LoginGate` (rules, signed cookie), `LoginGateSubscriber` (404 for wp-login.php and /wp-admin/ until the secret address is opened; XML-RPC logins off), `Admin\SecurityAdminController` (Security page). Recovery: `define( 'BS_DISABLE_LOGIN_GATE', true );` in wp-config.php |
| `Gdpr\` | GDPR module per `~/Desktop/gdpr/SPEC.md` (on by default — privacy by default; `Enable GDPR` switch on the General page, option `bs_gdpr_enabled`). `GdprSettings`: categories and their sub-options ("services") edited on the GDPR page and stored in `bs_gdpr_settings`, law mode (`optin` / `optout` + GPC), popup, consent lifetime, controller / DPO / supervisory authority contacts, retention and minimum age; consent version bumps by itself when categories/services change. Consent cookie `bs_consent` = `<version>~<consent id>~<unix>~<keys>~<signature>`: the id is issued and HMAC-signed by the `GdprConsent` endpoint (`GdprSettings::sign()`), `allows()` trusts only a verifying cookie; a category key is in it only when all its services are allowed (`resolve()`). `ScriptBlocker`: output buffer on the final HTML (`Dom\HTMLDocument`, PHP 8.4+), holds back other-site scripts/iframes, tracking pixels and listed fonts/styles (`data-bs-consent` + `type=text/plain` / `data-bs-src`); started at `template_redirect` 10000, after the static cache's buffer. `GdprSubscriber`: popup, re-acceptance notice, Consent Mode v2, `[bs_cookie_declaration]` / `[bs_privacy_request]`, exporter / eraser, daily WP-Cron `bs_gdpr_daily` → `Retention` (also run on admin load when `DISABLE_WP_CRON`), last login meta. Tables (`GdprSchema`, migrations `2026_12_16_*`): `bs_gdpr_consents` (`ConsentLog`, proof incl. action, policy version, banner hash, locale, page, UA; erasure anonymises), `bs_gdpr_requests` + `_request_events` (`RequestStore` / `RequestService`: guest verification, 30-day due date, one extension ≤ 90 days), `bs_gdpr_processing` (`ProcessingRegister`, Art. 30), `bs_gdpr_breaches` (`BreachLog`, 72 h), `bs_gdpr_policies` + `_acceptances` (`Policies`). `ProfileDetails` (user meta), `ExportArchive` / `ZipWriter` (ZIP with JSON + HTML), `Csv` (formula-safe), `GdprMailer` (emails `gdpr_*` in `EmailTemplates::events()`). Admin: `Admin\GdprAdminController` (`admin-post.php`), bundle `assets/admin-gdpr`. Popup: `template-parts/gdpr/cookie-consent.php` + `assets/frontend/vite/src/js/cookie-consent.ts` (`window.bsConsent.has/open/services`, event `bs:consent` with `{keys, services, categories}`). Endpoints `GdprConsent`, `GdprRequest`, `GdprRequestVerify`, `ProfileData`, `ProfileDelete`, `ProfilePrivacy`, `ProfileDetailsUpdate`, `ProfileRequest`, `ProfileExport`, `ProfileAccept`. Hold a script back by hand with `<script type="text/plain" data-bs-consent="statistics">`; a new theme cookie must be listed in `GdprSettings::services()` and gated with `GdprSettings::allows()`; a plugin lists its cookie through the `bs_gdpr_services` filter (bs-store does, for `bs_store_cart`) |
| `Profile\` | The profile page (`/profile/`, `/en/profile/`) is the account hub: plugins add sections (tiles + server-rendered panels at `/profile/<section>/…`) through the `bs_profile_sections` filter and fields to Personal information through `bs_profile_details`. With no plugin hooked in it is the original profile card. BS Store adds orders, addresses, credit slips, vouchers, returns and shop details there while the store is on; `/shop/my-account/…` 301s to the matching profile URL |
| `Email\` | Email templates edited in the block editor. `EmailTemplates`: the emails the theme sends ("events", each with its placeholders such as `{code}`), the `bs_email_template` post type (admins only; no menu entry of its own — it is the "Email Templates" tab of the Email page, next to "Configuration", both printed by `EmailTemplateSubscriber::render_tabs()`), lookup of the newest published template for an event, starter markup. `EmailBlockRenderer`: HTML of the seven email blocks (`includes/Blocks/email-*`, editor code in `Blocks/shared/email-blocks.js`, registered only while a template is edited) — tables with inline styles, no classes; fills placeholders with escaped values. `EmailTemplateSubscriber`: post type, allowed blocks, settings box (event + subject), preview and starter templates via `admin-post.php`. `Services\EmailTemplate` uses a published template when one exists (`custom()`, `subject()`), else its built-in email. A new email needs an entry in `EmailTemplates::events()` and a `custom()` call in its `Services\EmailTemplate` method |
| `Cdn\` | Media CDN, independent of the cache: `CdnSettings` (providers), `S3Client` (SigV4 PUT/HEAD/DELETE, no SDK), `MediaSync` (copy + skip-if-identical), `CdnSubscriber` (URL rewriting on the public site only, upload/delete hooks), `Admin\CdnAjaxController` |
| `Cache\` | Tiered object cache: `BackendInterface` + Apcu/Redis/Memcached/Hybrid/Runtime backends, `TieredObjectCache` (WP_Object_Cache impl), `InvalidationService`, `Attributes\CacheableResponse`, `Admin\CacheStatsService`, `Admin\CacheAjaxController` |
| `RestApi\CacheMiddleware` | `rest_pre_dispatch` / `rest_post_dispatch` filter pair; reads `#[CacheableResponse]` attribute on each route's callback, honors `X-BS-Cache-Bypass` header, sets `X-BS-Cache: HIT|MISS|BYPASS|SKIP` |

### Database Access Layer

All custom theme data access uses direct `$wpdb` queries with prepared statements. Table names use `$wpdb->prefix . 'bs_' . $table_key`. Search uses two tables: `bs_search_index` (post data) and `bs_search_trigrams` (trigram index).

### Frontend Architecture

Vanilla ES6 classes (no framework). Independent Vite builds per context: frontend, auth pages, profile pages, customizer, and one `admin-*` bundle per admin page (sharing `assets/_admin-shared/`). SCSS for styling with BEM-like naming.

### Cache Architecture

Tiered Runtime → APCu → Redis cache via `wp-content/object-cache.php` drop-in. Drop-in is a thin loader that delegates to `BlazingSun\Cache\TieredObjectCache` (theme-autoloaded). Backend modes: `hybrid` | `apcu` | `redis` | `memcached` | `runtime` (none). Chosen in the Optimization admin tab, which writes `wp-content/.bs-cache-backend` (a file, because the drop-in runs before the database is readable), or at deploy time via `WORDPRESS_CACHE_BACKEND`. A backend that is not installed or not reachable falls back to per-request memory. Group-versioned for constant-time `flush_group()`. REST endpoints opt into response caching via `#[CacheableResponse(ttl, group, vary)]` attribute on the handler method; bypass via `X-BS-Cache-Bypass: 1` request header. See README.md → Cache.

### Static HTML cache

`Optimization\StaticCacheGenerator` / `StaticCacheSubscriber` / `StaticCacheInstaller` + `static-cache-serve.php`. Pages are stored in `wp-content/cache/bs-static/<path>/index.html`: saved on the first anonymous visit (or all at once via Generate), cleared on any content/menu/theme-setting change and twice a day. Served without WordPress three ways, all with the same rules (anonymous GET/HEAD, no query string, never wp-admin/wp-json): the nginx `try_files` in `docker/nginx/default.conf`, an `.htaccess` block for Apache/LiteSpeed shared hosting, and the `wp-content/advanced-cache.php` drop-in as PHP fallback (needs `WP_CACHE`). Change the rules in all three places together; `tests/foundation/Optimization/StaticCacheTest.php` covers the PHP one.

### Migrations

Laravel-style, run from wp-admin → Blazing Sun Theme → Migrations (Up / Down per file, Run all pending, Roll back last batch). Files live in the theme's `migrations/{tables,data,seeds}/` (run in that order, then by file name — prefix with `YYYY_MM_DD_HHMMSS_`) and `return new class() extends Migration { up(); down(); }`; throw to fail. `Database\Migrations\Migrator` runs them and keeps state in the `bs_migrations` option; `Theme\Admin\MigrationsAdminController` handles the page's `admin-post.php` forms (no JS bundle). File template: theme README.md → Migrations.

### Authentication Flow

JWT tokens for stateless API auth + cookie fallback. Rate-limited login. Email activation codes. Password reset tokens. Endpoints in `includes/RestApi/Endpoints/`.

### REST API Namespaces

- `blazing-sun/v1/` — Public endpoints (search, blog, translations, fonts)
- `blazing-sun-auth/v1/` — Auth endpoints (login, register, profile, password reset)

## Key Conventions

- Use `$wpdb` with prepared statements for all custom table operations
- Everything the theme puts in a shared namespace carries the `bs` prefix: `bs_` for PHP functions, options, post/user meta (`_bs_` when hidden), AJAX actions (`bs_admin_*`), nonces and HTML ids in wp-admin; `bs-` for CSS classes (utilities too: `bs-df`, `bs-aic`), SCSS variables (`$bs-`), CSS custom properties (`--bs-`), `data-bs-*` attributes and frontend ids; `bs` + CamelCase for JS globals (`bsToast`). The old `ct-` / `ct_` / `blazing_sun_` prefixes and the name "BS Custom" must not come back. `Theme\PrefixMigration` renames data stored under the old names once per site. WordPress-conventional classes (`site-main`, `entry-title`, `menu`, `widget_*`) and the `blazing-sun` slug (text domain, REST and block namespaces, script handles) stay as they are.
- New REST endpoints that serve idempotent reads should add `#[CacheableResponse]` and choose an appropriate cache group (see taxonomy in README.md)
- WordPress VIP coding standards enforced via PHPCS (`vendor/bin/phpcs`)
- PHP tests use stubs (no WP dependency at test time)
- JS tests use jsdom environment via Vitest
- Each Vite build is self-contained with its own `node_modules`
- Boolean settings normalized via `bs_normalize_boolean()` helper (in `functions-template.php`)
- Search bar HTML centralized in `bs_custom_render_search_bar()` helper (in `functions-header.php`)
- Blocks (`includes/Blocks/<slug>/`): every title starts with `BS `; always server-rendered via `render.php`; editor code is React through `wp.element` (no build step; `@wordpress/data` only where a block needs editor store data); frontend behaviour uses the Interactivity API as a `viewScriptModule` (`view.js`, or the shared `shared/blog-view.js` for both blog blocks). `tests/foundation/Blocks/BlockMetadataTest.php` enforces this.
- Patterns (`patterns/*.php`, registered by WordPress itself): slug `blazing-sun/<file name>`, category `blazing-sun` first, only Blazing Sun presets (`bs-*` colours, core spacing 20–80, font sizes up to `x-large`), demo images in `assets/patterns/`. 19 content patterns are ported from the WordPress default theme Ipsum (marked in their header); its header, footer and archive patterns are not used because Blazing Sun renders those in PHP. `tests/foundation/Patterns/PatternFilesTest.php` enforces this.
- Position-based rendering: header.php handles `top_header`/`header` positions; footer.php handles `footer`/`bottom_footer`/floating positions

## Quality Status

- **PHPCS** (WordPress-VIP-Go + WordPressVIPMinimum): `0 errors / 0 warnings` across ~418 files. Baseline is enforced — any new code must keep the count at zero.
- **PHPUnit 10**: `747 / 747` passing, 0 errors, 0 failures. The (pre-existing) 10 errors + 23 failures that shipped in prior sessions were eliminated by (a) adding missing stub functions (`wp_list_pluck`, `update_postmeta_cache`, `wp_list_filter`, `get_page_template_slug`, `WP_Filesystem`), (b) materializing `/tmp/wp-stub/wp-admin/includes/*.php` stub files in `tests/bootstrap.php`, (c) converting `SeoMetaHelper`'s function-local `static $cache` and `MetaTags::$site_logo_cache` from leak-across-tests statics to resettable class state, (d) aligning test expectations to the live `translations/*.json` data.
- **Vitest**: 122/122 passing.

## Translations workflow

`languages/blazing-sun.pot` holds every translatable string of the theme; each `<locale>.po` holds all of them too (untranslated ones are empty and show in English). After adding or changing strings run `wp-content/themes/blazing-sun/languages/update.sh` (re-extracts the POT with WP-CLI in the Docker stack, merges every `.po`, compiles the `.mo` files). `python3 languages/check.py <locale>.po` lists translations whose placeholders or HTML tags do not match the original.

## Agents and skill

- Skill `blazing-sun-dev` (`.claude/skills/blazing-sun-dev/SKILL.md`): the patterns and checks shared by the theme (backend, admin pages, frontend, blocks, translations) and the `bs-*` plugins.
- Agent `blazing_sun_theme_developer`: development and translation work; loads that skill first.
- Agent `bs-design`: visual work; the admin and public design rules.

## BS Store plugin (`wp-content/plugins/bs-store`)

Online store with the functions of thirty bees (source for reference: `~/Desktop/thirtybees`; behaviour and table shapes are reproduced, its code is not copied — it is OSL-3.0). Switched on at Blazing Sun Theme → Add-ons → BS Store. The store adds nothing to the WordPress menu: every store screen is a page outside the menu and `templates/admin/navigation.php` prints the store's own menu bar above it (owner's decision). Tables `bs_store_*` (`data/*.sql`; first-install rows in `data/seeds/*.sql`, each run once — raise `BS_STORE_DB_VERSION` in `bootstrap.php` after changing `data/`). A menu section is a class in `src/Admin/Sections/` (found by file name); a new admin screen is one entry in its section plus a model (`src/Model`, extends `ObjectModel`, columns in `definition()`) and a table file; `Controller\AdminController`, `Admin\ListTable` and `templates/admin/{list,form}.php` serve every screen. Settings: `Service\Configuration` (`BS_*` names, per shop / shop group / global). Built: every back-office section (Catalog, Orders, Customers, Price Rules, Payment, Shipping, Localization, Preferences, Advanced Parameters, Stock) and the public store under `/shop/` (catalogue, cart, checkout, my account; `Controller\Storefront*`, `CheckoutController`, templates in `templates/public/`, public REST API `bs-store-front/v1`; the ERP webservice is `bs-store/v1`). Payment methods are classes in `src/Payment/Methods/` (cash on delivery, pay at store, bank wire, Stripe, PayPal — no SDKs). Orders are created only through `Service\OrderServices::build()` (`->payments->start()` / `->orders->create_from_cart()`), status changes through `OrderStateService::change()`. PDF documents use TCPDF from the plugin's own `vendor/` (`composer install --no-dev` in the plugin; upload `vendor/` to hosts without composer). After a change that alters a catalogue page outside a store admin screen call `do_action( 'bs_store_catalog_changed' )`. Shop migrations (Advanced Parameters → Import from thirty bees / Import from WooCommerce): read-only DB connection, dry run, chunked resumable run, per-entity report, Undo; built on `Service\Migration\*` (`ShopImport` + a `SourceReader` per shop type, WooCommerce in `Migration\Woo\*`, HPOS and legacy order storage); pages share `Admin\Pages\ImportPage`. A WooCommerce demo shop for testing lives in `/home/milner/Desktop/woodemo` (http://127.0.0.14). Headless Store API (for a separate frontend or a Flutter app): `src/Controller/Api`, `src/Service/Api`, documented in `docs/API.md` and `GET bs-store-front/v1/openapi.json`; off until `BS_API_HEADLESS` is switched on under Advanced Parameters → Store API. An app sends no cookies: the cart travels in the `X-BS-Cart` header, the customer in the theme's JWT `Authorization: Bearer` token, and the nonce is required only on cookie requests (rules in `Service\Api\ApiPolicy`). Store pages (Store, Cart, Checkout, My account + private category and product template pages) are WordPress pages built from the 20 `BS Store` blocks (`blocks/<slug>/`, server-rendered through `Blocks\BlockRenderer`, which prints the same template parts as the PHP fallback); chosen on Preferences → Store Pages (`BS_PAGE_*`); `/shop/…` URLs stay, the pages' own URLs 301 there; without a page the PHP template is used. Admin UI components (follow `docs/ADMIN-DESIGN.md`): `Admin\Ui\{Badge,StatusIcon,Toolbar,Kpi,FieldAddon,EmptyState,RowMenu}`, list card with filter row, bulk actions and per-page choice in `ListTable`/`list.php`, form cards with `section`/`prefix`/`suffix`/`required` spec keys and a sticky Save / Save and stay / Cancel footer. Images: store image types (`bs_store_image_type`, Preferences → Image types) become WordPress sizes `bs-store-<name>` made by `Service\Images\ImageGenerator` in the chosen format (WebP/AVIF with a JPEG/PNG copy); print store images only through `Service\Images\ImageMarkup` (width/height, srcset, lazy/eager, `<picture>`, placeholder for missing files); Preferences → Regenerate and check images. Geolocation (Preferences → Geolocation, and Preferences → MaxMind Geolocation = thirty bees' `maxmindgeoip2` screen): country from a GeoLite2 City/Country file (uploaded as .mmdb / .mmdb.gz / MaxMind's .tar.gz — pure-PHP `Service\Geolocation\TarReader`, no phar —, downloaded with the owner's MaxMind account ID + licence key, or put by FTP at the fixed `uploads/bs-store-private/geoip/GeoLite2-City.mmdb`) or DB-IP Lite (or Cloudflare's header when switched on), `REMOTE_ADDR` only; while on, store pages are never statically cached. Admins are never limited except while "Preview the shop as this IP" is on (signed admin-only cookie `Service\Geolocation\PreviewCookie`, banner on the storefront). Every yes/no setting is drawn with `Admin\SwitchField` (thirty bees' YES | NO pill; one real checkbox underneath, so handlers read it as before; styles `.bs-store-switch` in `assets/css/store-admin.css`). Extensions add menu sections to the store panel through the `bs_store_section_classes` filter (slug => class with a static `section()`). Strings: `languages/bs-store.pot`, Serbian in `bs-store-sr_RS.po` (Latin script); `languages/update.sh` re-extracts and merges. Tests: `../../themes/blazing-sun/vendor/bin/phpunit` from the plugin folder.

## BS Booking plugin (`wp-content/plugins/bs-store-booking`)

Extension of BS Store (needs it; switched on at Add-ons → BS Booking). Its screens are the "Booking" section of the store panel (Calendar, Blocked times, Special dates, Settings) through `bs_store_section_classes`, plus a Booking tab in the product editor (`bs_store_product_tabs`). A bookable product sells times: weekly hours, special dates, owner blocks; buffers before/after are never sold (one booking's buffer may meet the next one's). Free times come from the pure `Service\SlotFinder`; `BookingService` holds a time in a transaction with `SELECT … FOR UPDATE` on the product's `bs_store_booking_product` row, so two buyers cannot get the same time. A booking rides on the store's cart line as a personalisation entry (line quantity = price units), so prices, taxes, vouchers, payments, emails and PDFs are the store's own. Confirmed on the order's first status, cancelled with cancelled / refunded / payment-error. Times stored in UTC. Store hooks it uses: `bs_store_loaded`, `bs_store_stock_is_available`, `bs_store_product_replaces_cart_form`, `bs_store_product_buy`, `bs_store_template_path`, `bs_store_account_menu`. API: `docs/API.md` section 9 of bs-store.

## BS Marketplace plugin (`wp-content/plugins/bs-store-marketplace`)

Extension of BS Store (same layout as BS Booking; "Marketplace" section of the store panel: Sellers, Seller products, Earnings, Payouts, Settings). Registered users apply to open a shop (`bs_store_mp_seller`; admin approves unless auto-approve is on); a seller's product is a normal store product owned through `bs_store_mp_product` (optional moderation) and shown only while shop open AND approved AND enabled. Sellers work on the public site under `/shop/seller/…` (dashboard, products, orders, payouts, profile) and never get wp-admin capabilities; every seller route checks ownership (`Service\SellerAccess`). Public shop page `/shop/seller/<slug>/`. One store order per checkout (payments, invoices, refunds stay the store's) plus `bs_store_mp_order` rows per seller: earning = seller's lines with tax − their share of discounts − commission (`Service\Commission`: global / category / seller rate) + their share of shipping; credit slips reduce it; payouts are recorded by hand (no Stripe Connect). BS Exchange (`src/Exchange/`): sellers swap products open to exchange; offer → counter → accept (stock −1 each, given back on expiry/cancel) → the payer of the difference pays through a store cart with a hidden "Exchange surcharge" line (bank wire / Stripe / PayPal only, through the store's `bs_store_payment_methods` filter; difference 0 = confirmation only) → both ship and confirm receipt → the payee is credited the difference minus commission. State rules in `Exchange\ExchangeRules`, history in `bs_store_mp_exchange_event`. API: bs-store `docs/API.md` section 10.

## Notifications (bs-store `src/Notify/`) and BS Abandoned Carts (`wp-content/plugins/bs-store-recovery`)

Store-wide channels for any feature: `Notify\NotificationService` sends a `Message` to a `Recipient` through channels (email via the store layout; SMS: Twilio, Infobip, Vonage, generic HTTP gateway; push: built-in Web Push (VAPID + RFC 8291 encryption with openssl), Firebase HTTP v1, Bloomreach event connector, signed webhook) — plain `wp_remote_post`, no SDKs. Store section "Notifications": Channels, Message templates, Message log. Tables `bs_store_notification_{log,template,consent}`, `bs_store_push_subscription`. Consent: email to registered customers by default (guests only after opt-in when GDPR mode is on), SMS and push only after explicit opt-in; every message has a signed unsubscribe link; the store registers a privacy exporter/eraser for these. Store events for listeners: `bs_store_cart_changed`, `bs_store_checkout_step` (`Service\StoreEvents`). BS Abandoned Carts follows abandoned carts and checkouts (furthest step), sends up to 3 reminder steps per kind with channel fallback, quiet hours and a frequency cap, optional single-use voucher, signed recovery links, and attributes recovered revenue; runs on WP-cron every 5 minutes (real cron advised on a VPS).

## Customizer label translations

Bare English labels passed to `ControlFactory::color_pair/range/checkbox/...` (e.g. `'Background Color'`, `'Font Size'`) are mapped to their translated versions via `includes/Customizer/Support/CustomizerLabels::map()` — a single static array whose values are literal `__('...', 'blazing-sun')` calls so gettext extractors and PHPCS both see the msgids. `ControlFactory::localize_label()` reads the map on every control registration. Adding a new raw label anywhere in the theme: add one entry to the map and one msgid to `languages/{locale}.po`, then `msgfmt`.

Gutenberg PluginSidebar strings (SEO panel + Custom CSS/JS panel) are translated through `wp_set_script_translations()` reading `languages/blazing-sun-{locale}-{handle}.json` JED files.

## Refactor debt

- `BlazingSun_Theme` god-class in `functions.php` (~3,200 lines, 76 methods) is still in the global namespace. Should be carved into focused classes under `BlazingSun\Theme\` (Bootstrap, BlogControl, LanguageRouter, AssetEnqueue, AdminPanel, WidgetRegistry, CptRegistry, BlockRegistry, …). Skipped during the includes/ migration because every method touches shared `$this` state and decomposition needs live-site integration testing. Track as its own task.

# currentDate
Today's date is 2026-04-19.
