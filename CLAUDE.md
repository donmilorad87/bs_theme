# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

BS Custom WordPress Theme (`ct-custom`) — a production WordPress theme with PHP 8.2+, Eloquent ORM, vanilla ES6 frontend, JWT auth, multilingual support, SEO, and Docker infrastructure.

**Theme path:** `wp-content/themes/ct-custom`
**PHP namespace:** `BSCustom\` (PSR-4 autoloaded from `src/`)

## Commands

All commands run from the theme directory (`wp-content/themes/ct-custom`) unless noted.

### Docker (from project root)
```bash
docker compose up --build -d          # Start environment
docker compose down                   # Stop (keep data)
docker compose down -v                # Stop + delete data
docker compose logs -f wordpress      # Watch WordPress logs
```
Local URLs: `https://blazingsun.local/` (site), `https://blazingsun.local/wp-admin/` (admin: admin/admin), `https://blazingsun.local/phpmyadmin/`

### PHP Tests (PHPUnit 10, 134 tests)
```bash
vendor/bin/phpunit                         # All tests
vendor/bin/phpunit --testsuite auth        # Auth suite only
vendor/bin/phpunit --testsuite multilang   # Multilang suite
vendor/bin/phpunit --testsuite seo         # SEO suite
vendor/bin/phpunit --filter MetaTagsTest   # Single test class
```
Tests use WordPress stubs (`tests/bootstrap-wp-stubs.php`) for offline testing without a running WP instance.

### JavaScript Tests (Vitest 3, 107 tests)
```bash
cd assets/frontend/vite
npm test                                          # All tests
npm run test:watch                                # Watch mode
npx vitest run src/js/auth-page-flows.test.js     # Single file
```

### Frontend Builds (4 separate Vite configs)
```bash
# Frontend (main site) — builds app.js, share.js, app.css
cd assets/frontend/vite && npm run build

# Backend (admin) — builds admin.js, app.css
cd assets/backend/vite && npm run build

# Frontend Auth (login/register) — builds auth-app.js, auth-app.css
cd assets/frontend-auth/vite && npm run build

# Customizer — builds preview/control JS
cd assets/customizer/vite && npm run build
```
Each Vite config outputs to `../js/` and `../css/` relative to its directory.

### PHP Linting
```bash
vendor/bin/phpcs .       # Check WordPress coding standards
vendor/bin/phpcbf .      # Auto-fix
```

## Architecture

### PHP Backend (`src/`)

| Namespace | Purpose |
|-----------|---------|
| `Models\` | Eloquent ORM models — `AbstractBsModel` base + 25 concrete models for theme data tables + `MediaRef` for media tracking + `BsSchemaManager` for schema creation |
| `Storage\` | `ThemeDataStore` — central data layer, delegates to Models for all DB operations |
| `RestApi\` | JWT/cookie-authenticated REST endpoints, `GlobalThrottle` rate limiter |
| `Seo\` | Meta tags, breadcrumbs, Schema.org JSON-LD, sitemaps, redirects, llms.txt |
| `Multilang\` | URL-based language switching, CLDR plural rules, hreflang, translation service |
| `Customizer\` | Theme customizer panels, font manager, dynamic CSS |
| `Admin\` | Admin column filters for pages/posts/menus by language |
| `Optimization\` | Asset optimization, WebP auto-conversion |
| `Cpt\` | Custom post types (contact forms, contact messages) |
| `Widgets\` | 4 custom widgets + language filter |

### Data Model Pattern

All 25 theme data tables share identical schema via `AbstractBsModel`:
```
id | record_key | language_code | payload (JSON) | attachment_ids | created_at | updated_at
```
`BsSchemaManager` creates tables via Illuminate Schema Builder. `ThemeDataStore` provides the high-level API (`upsert_row`, `get_row`, `delete_row`, etc.) and delegates to models.

The `MediaRef` model has a different schema for tracking attachment usage across tables.

### ORM Layer

Uses `dbout/wp-orm` v4.3 (Eloquent for WordPress). Built-in models available: `Post`, `Option`, `User`, `PostMeta`, `UserMeta`, `Comment`, `Page`, `Attachment`. Custom models extend `Dbout\WpOrm\Orm\AbstractModel`.

### Frontend Architecture

Vanilla ES6 classes (no framework). Four independent Vite builds for different contexts (frontend, backend admin, auth pages, customizer). SCSS for styling with BEM-like naming.

### Authentication Flow

JWT tokens for stateless API auth + cookie fallback. Rate-limited login. Email activation codes. Password reset tokens. Endpoints in `src/RestApi/Endpoints/`.

## Key Conventions

- **No raw `$wpdb`** — use Eloquent models (only exception: `AssetOptimizer` debug query logging)
- Theme data CRUD goes through `ThemeDataStore` static methods, which delegate to ORM models
- WordPress coding standards enforced via PHPCS
- PHP tests use stubs (no WP dependency at test time)
- JS tests use jsdom environment via Vitest
- Each Vite build is self-contained with its own `node_modules`
