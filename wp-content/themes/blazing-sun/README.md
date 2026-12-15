# Blazing Sun

WordPress theme by Blazing Sun, built on the Underscores (`_s`) starter theme.

PHP follows the **WordPress VIP coding standards** (`automattic/vipwpcs`). All
PHP code lives under the single root namespace `BlazingSun\`, autoloaded via
PSR-4 from `includes/` (the WordPress VIP layout convention). Sub-namespaces
mirror the directory tree (e.g. `BlazingSun\Template\Blog` → `includes/Template/Blog.php`).
JavaScript is vanilla ES6 organized into classes, bundled with Vite.

---

## Requirements

- PHP 8.6+
- Node.js 18+
- Composer
- Docker & Docker Compose (for local development)

---

## Local Development Setup

### 1. Start Docker Environment

```bash
# Add to /etc/hosts
192.168.0.109 local.wordpress.com

# Start all services
docker compose up --build -d
```

First run takes 2-3 minutes. Wait for WordPress setup to complete:

```bash
docker compose logs -f wordpress | grep '\[entrypoint\]'
# Wait for: [entrypoint] WordPress setup complete!
```

### 2. Access

| URL | Purpose |
|-----|---------|
| `https://local.wordpress.com/` | WordPress site |
| `https://local.wordpress.com/wp-admin/` | Admin panel (`admin`/`admin`) |
| `https://local.wordpress.com/phpmyadmin/` | Database management |

### 3. Frontend Build

```bash
cd wp-content/themes/blazing-sun/assets/frontend/vite
npm install
npm run dev       # Watch mode (HMR)
npm run build     # Production build
```

### 4. PHP Dependencies

```bash
cd wp-content/themes/blazing-sun
composer install
```

### 5. Coding Standards (PHP CodeSniffer + VIP)

```bash
cd wp-content/themes/blazing-sun
vendor/bin/phpcs                # Lint against WordPress-VIP-Go + WordPressVIPMinimum
vendor/bin/phpcbf               # Auto-fix what's safe
```

---

## Project Structure

```
blazing-sun/
  assets/
    frontend/vite/          # Main site Vite build (app.js, share.js, app.css)
    admin-*/vite/           # One Vite build per admin page (admin-app.js, app.css)
    _admin-shared/          # SCSS + TypeScript shared by every admin page bundle
    backend/                # Hand-written admin-extra.{js,css} still loaded on all admin pages
    frontend-auth/vite/     # Login/register Vite build (auth-app.js, auth-app.css)
    frontend-profile/vite/  # Profile page Vite build (profile-app.js, profile-app.css)
    customizer/vite/        # Customizer Vite build (controls.js, preview.js)
  includes/                 # PHP classes (PSR-4: BlazingSun\, WordPress VIP convention)
    Admin/                  # Admin column filters (language, page)
    Blocks/                 # Gutenberg block PHP + shared editor JS/CSS
    Contracts/              # Interfaces
    Cpt/                    # Custom post types (contact forms, messages)
    Customizer/             # Theme customizer panels, font manager, dynamic CSS
    Database/               # Migrations, schema helpers
    Multilang/              # URL-based language switching, CLDR plural rules, translations
    Optimization/           # Asset optimization, WebP auto-conversion
    Patterns/               # Block pattern definitions
    RestApi/                # JWT/cookie-authenticated REST endpoints
    Search/                 # Trigram-based fuzzy search (indexer, engine, settings)
    Seo/                    # Meta tags, breadcrumbs, Schema.org, sitemaps, redirects, llms.txt
    Services/               # JWT auth service
    Sidebar/                # Sidebar management + layout
    Storage/                # $wpdb data-access classes
    Template/               # Template classes (Header, Footer, Blog, Homepage, …) + BC shim files
    Theme/                  # Core ThemeSettings + bootstrap
    Traits/                 # Reusable PHP traits
    Widgets/                # Custom widgets (social icons, company info, etc.)
  template-parts/           # Template components
    auth/                   # Login, register, forgot-password, profile
  template-admin/           # Admin page templates + partials
  tests/                    # PHPUnit test suites (auth, multilang, seo)
  Documentation/            # Project documentation
```

---

## Migrations

Laravel-style migrations, run from **Blazing Sun Theme → Migrations** in wp-admin. The page lists every file with its status, batch and run time, and has **Up** / **Down** per migration plus **Run all pending** and **Roll back last batch**.

```
migrations/
  tables/   # new tables, new columns, indexes
  data/     # changes to existing data (renames, backfills)
  seeds/    # initial / demo rows
```

Folders run in that order, files inside a folder by name, so prefix them with a timestamp: `migrations/tables/2026_12_06_120000_create_orders.php`. A file returns an anonymous class; throw from `up()` / `down()` to report a failure (the migration is then not recorded).

```php
<?php
use BlazingSun\Database\Migrations\Migration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return new class() extends Migration {

	public function up(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( "CREATE TABLE {$this->table( 'orders' )} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			total decimal(10,2) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id)
		) {$wpdb->get_charset_collate()};" );
	}

	public function down(): void {
		global $wpdb;
		$wpdb->query( "DROP TABLE IF EXISTS {$this->table( 'orders' )}" );
	}
};
```

What has run is stored in the `bs_migrations` option. Code: `includes/Database/Migrations/` (`Migration`, `Migrator`), `includes/Theme/Admin/MigrationsAdminController.php`.

## Testing

### PHP Tests (PHPUnit 10 — 563 tests, all green)

```bash
cd wp-content/themes/blazing-sun
vendor/bin/phpunit                        # All tests (563 / 563 passing)
vendor/bin/phpunit --testsuite auth       # Auth tests only
vendor/bin/phpunit --testsuite multilang  # Multilang tests
vendor/bin/phpunit --testsuite seo        # SEO tests
vendor/bin/phpunit --filter MetaTagsTest  # Single test class
```

Tests run entirely offline via WordPress stubs in `tests/bootstrap-wp-stubs.php`. `tests/bootstrap.php` materializes a minimal stub tree at `/tmp/wp-stub/wp-admin/includes/` so production code that does `require_once ABSPATH . 'wp-admin/...'` resolves cleanly. The stub files declare `WP_Filesystem()` as a no-op so helpers that probe for it succeed gracefully.

### JavaScript Tests (Vitest 3 — 107 tests, all green)

```bash
cd wp-content/themes/blazing-sun/assets/frontend/vite
npm test                                  # All tests (107 / 107 passing)
npm run test:watch                        # Watch mode
npx vitest run src/js/auth-page-flows.test.js  # Single file
```

Total: **670 tests** across PHP and JavaScript, all passing.

---

## Key Features

- **Fuzzy Search**: Trigram-based database search with word-boundary padding (tolerates ≈2-letter typos per word), admin reindex/exclusion controls, Customizer position + full color styling, matched-word highlighting in the dropdown
- **Authentication System**: Custom login, registration, password reset with JWT tokens, rate limiting, activation codes
- **Multilingual Support**: CLDR plural rules, language detection, URL-based language switching, translation management. Customizer labels and Gutenberg sidebar strings translate for any locale via per-script JED JSON files + `wp_set_script_translations()`
- **SEO**: Meta tags, Open Graph, Schema.org JSON-LD, XML sitemaps, breadcrumbs, hreflang, redirects, llms.txt. Per-post SEO edited via a 4-tab Gutenberg PluginSidebar
- **Frontend**: Vanilla ES6 classes bundled with Vite, SCSS with BEM-like naming
- **Theme Customizer**: Typography, colors, layout positions, dark/light toggle, scrollbar styling (width + radius + track/thumb/hover colors), full search-bar theming, live preview for every color and numeric setting
- **Per-page Custom CSS + JS**: Gutenberg PluginSidebar with CodeMirror editors (CSSLint + JSHint error squiggles). Code is stored as post meta and emitted on the front-end at priority 9999/99999 so it runs after and overrides the AssetOptimizer's combined bundle
- **Contact System**: CPT-based forms with REST API submission, email notifications, throttling
- **Optimization**: CSS/JS combining, WebP auto-conversion, asset versioning, tiered Runtime → APCu → Redis object cache, REST-API response cache via `#[CacheableResponse]` attribute
- **Profile Management**: User profile editing, avatar upload, password change

---

## REST API

| Namespace | Purpose |
|-----------|---------|
| `blazing-sun/v1/` | Public endpoints (search, blog, translations, fonts) |
| `blazing-sun-auth/v1/` | Auth endpoints (login, register, profile, password reset) |

All auth endpoints use JWT tokens or cookie-based authentication with rate limiting via `GlobalThrottle`.

---

## Docker Infrastructure

| Service | Image | Purpose |
|---------|-------|---------|
| MySQL | `mysql:latest` | Database (utf8mb4, 256M InnoDB buffer) |
| WordPress | `wordpress:latest` | PHP-FPM + WP-CLI + Composer + OPcache + APCu + Redis extension |
| Nginx | `nginx:latest` (custom) | HTTPS, HTTP/2+3, Brotli/Zstd compression |
| phpMyAdmin | `phpmyadmin:latest` | Database management UI |
| Redis | `redis:latest` | Shared object cache (AOF, 256 MB LRU) |

Configuration: `.env` at project root. See `Documentation/DOCKER_INFRASTRUCTURE/` for details.

---

## Documentation

| Topic | AI Reference | Developer Guide |
|-------|-------------|----------------|
| Tests | `Documentation/TESTS/TEST.md` | `Documentation/TESTS/TEST_USERS.md` |
| Docker | `Documentation/DOCKER_INFRASTRUCTURE/` | Same |
| Translations | `Documentation/TRANSLATIONS/TRANSLATIONS.md` | `Documentation/TRANSLATIONS/TRANSLATIONS_USER.md` |
| User Management | `Documentation/USER_MANAGEMENT/USER_MANAGEMENT.md` | `Documentation/USER_MANAGEMENT/USER_MANAGEMENT_USER.md` |

---

## Quality Gates

| Gate | Status | Command |
|------|--------|---------|
| PHPCS (WP-VIP-Go + VIPMinimum) | `0 errors / 0 warnings` across ~418 PHP files | `vendor/bin/phpcs` |
| PHPUnit 10 | `563 / 563` passing, 0 errors, 0 failures | `vendor/bin/phpunit` |
| Vitest | `107 / 107` passing | `cd assets/frontend/vite && npm test` |

All new code must keep these gates green. No `phpcs:ignore` comments in source code for VIP violations — use scoped `<exclude-pattern>` entries in `phpcs.xml.dist` when a file legitimately can't comply (and document the reason inline).

## License

GPLv2 or later.
