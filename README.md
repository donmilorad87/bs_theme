# Blazing Sun — WordPress Development Environment

Dockerized WordPress development environment for the **Blazing Sun** theme by Blazing Sun.

---

## Quick Start

### Prerequisites

- Docker & Docker Compose
- Add to `/etc/hosts`: `192.168.0.109 local.wordpress.com`

### Start

```bash
docker compose up --build -d
```

First run takes 2-3 minutes. The WordPress entrypoint installs core, activates the theme, and runs Composer in the background. Monitor progress:

```bash
docker compose logs -f wordpress | grep '\[entrypoint\]'
# Wait for: [entrypoint] WordPress setup complete!
```

### Access

| URL | Purpose |
|-----|---------|
| `https://local.wordpress.com/` | WordPress site |
| `https://local.wordpress.com/wp-admin/` | Admin panel (`admin` / `admin`) |
| `https://local.wordpress.com/phpmyadmin/` | Database management |

Your browser will warn about the self-signed SSL certificate — accept the exception to continue.

### Stop

```bash
docker compose down        # Stop (data persists in volumes)
docker compose down -v     # Stop and delete all data
```

---

## Docker Infrastructure

Four services orchestrated via `docker-compose.yml`:

| Service | Image | Role |
|---------|-------|------|
| **MySQL** | `mysql:latest` | Database — utf8mb4, 256M InnoDB buffer, 100 max connections |
| **WordPress** | `wordpress:latest` | PHP-FPM app server — WP-CLI, Composer, OPcache tuning, Redis + APCu extensions baked in |
| **Nginx** | `nginx:latest` (custom multi-stage build) | Reverse proxy — HTTPS, HTTP/2, HTTP/3 (QUIC), Brotli + Zstd + Gzip compression |
| **phpMyAdmin** | `phpmyadmin:latest` | Database UI — BooDark theme |
| **Redis** | `redis:latest` | Shared object cache (AOF persistence, 256 MB LRU) |
| **Elasticsearch** | `elasticsearch:9.5.7` (Elastic has no `latest` tag) | Optional search engine — only with `--profile vps`, see [Search](#search-mysql-or-elasticsearch) |

### Configuration

All environment variables are in `.env` at the project root:

```env
MYSQL_DATABASE=wordpress
MYSQL_USER=wordpress
MYSQL_PASSWORD=wordpress
LOCALE_URL=https://local.wordpress.com/
WP_ADMIN_USER=admin
WP_ADMIN_PASSWORD=admin
NGINX_PORT=80
NGINX_SSL_PORT=443
```

### Volumes & Bind Mounts

Theme, plugin, and upload directories are bind-mounted from the host for live editing:

| Host Path | Container Path |
|-----------|---------------|
| `./wp-content/themes/` | `/var/www/html/wp-content/themes/` |
| `./wp-content/plugins/` | `/var/www/html/wp-content/plugins/` |
| `./wp-content/uploads/` | `/var/www/html/wp-content/uploads/` |

Three named volumes persist database data, WordPress core files, and phpMyAdmin files across restarts.

---

## About the Theme

**Blazing Sun** is a WordPress theme built on the Underscores (`_s`) starter, using PHP 8.6+ with a single root namespace `BlazingSun\` PSR-4 autoloaded from `includes/` (WordPress VIP convention). PHP follows the **WordPress VIP coding standards**. The frontend is vanilla ES6 classes bundled with Vite and SCSS.

Key capabilities:

- **Authentication** — Custom login, registration, password reset with JWT tokens, rate limiting, activation codes
- **Multilingual** — CLDR plural rules, URL-based language switching, translation management, per-locale `.po/.mo` and per-script `.json` JED files
- **Profile Management** — User profile editing, avatar upload, password change, messaging
- **Customizer** — Font management, dynamic CSS, light/dark variants, export/import settings, search + scrollbar + per-post style controls, live preview for all color and numeric settings
- **Gutenberg Sidebars** — SEO sidebar (4 tabs) and Custom CSS/JS sidebar (CodeMirror with CSSLint/JSHint); both localized via `wp_set_script_translations`
- **Fuzzy Search** — Trigram-based, with word-boundary padding, tolerant of ≈2-letter typos
- **Per-page Custom CSS + JS** — Written to post meta, emitted at highest priority (wp_head 9999 / wp_footer 99999) so the code runs after — and overrides — the AssetOptimizer's combined bundle

---

## Project Structure

```
ctwptest/
  docker-compose.yml          # Service definitions
  .env                        # Environment variables
  docker/
    mysql/                    # mysql:latest + custom my.cnf
    wordpress/                # wordpress:latest + WP-CLI + Composer + APCu + Redis ext
    nginx/                    # nginx:latest multi-stage (Brotli/Zstd modules) + SSL certs
    phpmyadmin/               # phpmyadmin:latest + BooDark theme
    redis/                    # redis:latest + AOF + LRU 256MB tuning
  wp-content/
    themes/
      blazing-sun/              # Blazing Sun theme source
        includes/             # PHP classes — single root namespace BlazingSun\ (PSR-4, VIP layout)
        assets/               # Frontend builds (5 Vite configs + JS + SCSS)
        tests/                # PHPUnit + Vitest test suites
        phpcs.xml.dist        # WordPress-VIP-Go + WordPressVIPMinimum ruleset
        Documentation/        # Project documentation (see below)
    plugins/                  # WordPress plugins
    uploads/                  # Media uploads
```

---

## Cache (APCu + Redis tiered)

The stack ships a **3-tier object cache** plus a **REST API response cache**.

### Tiers

```
Request → Runtime memo (per-request)
       → APCu  (per PHP-FPM worker, ~µs)
       → Redis (cross-worker / cross-host, ~ms)
       → MySQL / source of truth
```

Reads check L0 → L1 → L2 in order; writes go to all available layers.
Hits in a higher tier promote down to the closer tiers.

### Backend selection

Set the backend via the `WORDPRESS_CACHE_BACKEND` env var or override at
runtime in **wp-admin → Blazing Sun Settings → Optimization → Cache backend**:

| Mode      | Behavior                                                         |
|-----------|------------------------------------------------------------------|
| `apcu`    | Runtime + APCu (single worker, fastest, no cross-worker sharing) |
| `redis`   | Runtime + Redis (cross-worker shared)                            |
| `hybrid`  | Runtime → APCu → Redis (recommended; default)                    |

If a backend is unreachable the cache degrades gracefully:
`hybrid` → drops to whichever of APCu/Redis is alive → finally to runtime-only.

The Optimization tab also surfaces live stats for both layers (hits/misses,
key counts, memory usage) and provides per-tier flush buttons.

### Cache groups

| Group               | Default TTL | Storage tier | Used by                         |
|---------------------|-------------|--------------|---------------------------------|
| `bs_options`        | 5 min       | APCu         | `get_theme_mod` / `get_option` wrappers |
| `bs_dynamic_css`    | until-save  | APCu         | Customizer-generated CSS        |
| `bs_seo_sitemaps`   | 1 h         | Redis        | XML sitemap blobs               |
| `bs_seo_schemas`    | 1 h         | Redis        | JSON-LD `@graph` payloads       |
| `bs_search_results` | 5 min       | Redis        | `/search` endpoint              |
| `bs_blog_query`     | 5 min       | Redis        | `/blog-query` endpoint          |
| `bs_translations`   | 1 h         | Hybrid       | `/translations`, `/resolve-translation` |
| `bs_rate_limit`     | varies      | Redis        | Cross-worker throttle counters  |
| `bs_captcha`        | 10 min      | Redis        | Contact form captcha tokens     |
| `bs_assets_inline`  | 1 day       | APCu         | Concatenated CSS/JS strings     |

Group-scoped flush is constant-time (group-version bump):

```bash
docker compose exec wordpress wp cache flush_group bs_search_results --allow-root
```

### REST API cache

REST endpoints opt in via the `#[CacheableResponse]` PHP attribute on their
handler method:

```php
use BlazingSun\Cache\Attributes\CacheableResponse;

#[CacheableResponse( ttl: 300, group: 'bs_search_results', vary: ['q', 'limit'] )]
public function handle( WP_REST_Request $request ): WP_REST_Response { ... }
```

The middleware reads/writes a serialized `WP_REST_Response` to the cache,
keyed by route + method + current language + the listed `vary` fields.

Every cached endpoint sets a response header so you can verify behaviour:

| Header value         | Meaning                                            |
|----------------------|----------------------------------------------------|
| `X-BS-Cache: HIT`    | Served from cache                                  |
| `X-BS-Cache: MISS`   | Computed fresh, stored                             |
| `X-BS-Cache: BYPASS` | Skip-header was sent; computed fresh, stored anyway |
| `X-BS-Cache: SKIP`   | Error or non-2xx response — not cached             |

### Skip the cache from a client

Send the **`X-BS-Cache-Bypass: 1`** request header to force a fresh
fetch (ignore the cache on read; the fresh response IS still written
back, so subsequent requests get the latest value):

```bash
# Cached path — second call returns X-BS-Cache: HIT
curl -sI 'https://local.wordpress.com/wp-json/blazing-sun/v1/search?q=test'

# Force a fresh compute even if a cached entry exists
curl -sI -H 'X-BS-Cache-Bypass: 1' \
  'https://local.wordpress.com/wp-json/blazing-sun/v1/search?q=test'
```

Accepted truthy values for the header: `1`, `true`, `yes`, `on` (case-insensitive).
Anything else (or absence) is treated as "use the cache normally".

### Invalidation

The `InvalidationService` wires WP hooks to bump the affected group
versions automatically:

| WP hook                    | Groups invalidated                                |
|----------------------------|---------------------------------------------------|
| `save_post`, `delete_post` | `bs_seo_sitemaps`, `bs_seo_schemas`, `bs_blog_query`, `bs_search_results` |
| `customize_save_after`     | `bs_dynamic_css`, `bs_options`                   |
| `updated_option` (`bs_*`)  | `bs_options`                                     |

### CLI cheatsheet

```bash
# Flush everything
docker compose exec wordpress wp cache flush --allow-root

# Flush one group (constant-time version bump)
docker compose exec wordpress wp cache flush_group bs_seo_sitemaps --allow-root

# Inspect Redis directly
docker compose exec redis redis-cli KEYS 'wp_*' | head
docker compose exec redis redis-cli INFO memory

# Inspect APCu (server-side)
docker compose exec wordpress php -r 'print_r(apcu_cache_info(true));'
```

## Search (MySQL or Elasticsearch)

The theme's site search (`GET /wp-json/blazing-sun/v1/search?q=…`) runs on one of two engines, chosen on **Blazing Sun Theme → Search → Search Engine**:

| Engine | Needs | Good at |
|--------|-------|---------|
| **MySQL** (default) | nothing — works on any shared hosting | typo-tolerant trigram match |
| **Elasticsearch** | an Elasticsearch server (VPS) | word forms (stemming), Serbian Latin ↔ Cyrillic (`кафа` finds `kafa`), č/ć/š/ž/đ without diacritics, typos |

- The MySQL index is **always** written, whatever the engine. If Elasticsearch does not answer (2 s timeout) or returns an error, search uses MySQL for the next 60 s and logs once per 5 minutes (`[bs-search]` in `wp-content/debug.log`). Writes that Elasticsearch missed are queued and replayed by WP-cron (`bs_search_es_retry`).
- Indexed text is what visitors read: `bs_translate(...)` expressions are resolved in the post's own language before indexing.
- "Reindex All" rebuilds both indexes in chunks; clicking it again resumes an interrupted rebuild. Rebuild after adding a site language (Elasticsearch gets one analyzer per language).
- Deploy-time default when nothing is saved on the page: `WORDPRESS_SEARCH_BACKEND=mysql|elasticsearch`, `WORDPRESS_ELASTICSEARCH_URL=http://elasticsearch:9200`.

Local testing of both setups:

```bash
docker compose up -d                                   # shared-hosting-like stack: no Elasticsearch, search on MySQL
docker compose --profile vps up -d                     # VPS-like stack: also starts Elasticsearch
# then Search → Engine: Elasticsearch, URL http://elasticsearch:9200, Save, Reindex All
docker compose --profile vps stop elasticsearch        # back to shared-hosting mode (choose MySQL on the Search page)
docker compose exec elasticsearch curl -s localhost:9200/_cat/indices?v
```

The local Elasticsearch has security switched off and is reachable only from the Docker network (no published port). On a real server switch security on and enter a username/password or an API key on the Search page.

---

## Documentation

Detailed documentation lives inside the theme at `wp-content/themes/blazing-sun/Documentation/`. Each topic has two files: an AI reference doc and a developer guide.

| Topic | AI Reference | Developer Guide |
|-------|-------------|----------------|
| Docker Infrastructure | [DOCKER_INFRASTRUCTURE.md](wp-content/themes/blazing-sun/Documentation/DOCKER_INFRASTRUCTURE/DOCKER_INFRASTRUCTURE.md) | [DOCKER_INFRASTRUCTURE_USER.md](wp-content/themes/blazing-sun/Documentation/DOCKER_INFRASTRUCTURE/DOCKER_INFRASTRUCTURE_USER.md) |
| Tests | [TEST.md](wp-content/themes/blazing-sun/Documentation/TESTS/TEST.md) | [TEST_USERS.md](wp-content/themes/blazing-sun/Documentation/TESTS/TEST_USERS.md) |
| Translations | [TRANSLATIONS.md](wp-content/themes/blazing-sun/Documentation/Translations/TRANSLATIONS.MD) | [TRANSLATIONS_USER.md](wp-content/themes/blazing-sun/Documentation/Translations/TRANSLATIONS_USER.MD) |
| User Management | [USER_MANAGEMENT.md](wp-content/themes/blazing-sun/Documentation/USER_MANAGEMENT/USER_MANAGEMENT.md) | [USER_MANAGEMENT_USER.md](wp-content/themes/blazing-sun/Documentation/USER_MANAGEMENT/USER_MANAGEMENT_USER.md) |

---

## Common Commands

```bash
# Rebuild a single service
docker compose build wordpress && docker compose up -d wordpress

# Run WP-CLI inside the container
docker compose exec wordpress wp theme list --allow-root --path=/var/www/html

# View logs
docker compose logs -f nginx

# Full rebuild (no cache)
docker compose build --no-cache && docker compose up -d

# Reset everything (fresh install)
docker compose down -v && docker compose up --build -d
```

---

## Deployment (GitHub Actions → wordpress.blazingsun.space)

Production is Hostinger shared hosting, deployed over SSH by `.github/workflows/ci-cd.yml` when a release tag is pushed:

```bash
git checkout master && git pull
git tag v1.2.3 && git push origin v1.2.3     # tests → release check → bundle → deploy → smoke test
```

- The tag is the version (written into the theme's `style.css` in the bundle); it must be higher than the last release and its commit must be on `master`.
- Pushes and pull requests only run the tests. `[deploy-only]` in the release commit's message skips the tests.
- Test groups (`tests/groups.json`): a push or PR picks its groups with a flag: `[test: seo]` or `[test: auth,gdpr]` in the head commit message (push) or the PR title (PR); `[test: all]` or no flag runs all, and an unknown name fails the run with the list of valid names. Release tags always run all. A manual run (Actions → Run workflow) takes **Test groups** instead. The 🧭 Test groups job (`scripts/ci/pick-groups.mjs`) decides and shows the groups and why in the run summary.
- `scripts/build-release.sh` builds the bundle (theme + every `bs-*` plugin, git-known files only, no tests or asset sources, `composer install --no-dev`). The built `assets/*/js` and `assets/*/css` are taken as committed: build and commit them before tagging.
- `scripts/deploy.sh` installs WordPress on the first deploy, then on every deploy: maintenance on, core update, rsync of `wp-content/themes/blazing-sun` and `wp-content/plugins/bs-*` (nothing else is touched; the theme's `translations/` only receives new files), static page cache emptied, maintenance off, `docker/smoke-test.sh`.
- Not done by the deploy: switching plugins on (Blazing Sun Theme → Add-ons) and theme migrations (Blazing Sun Theme → Migrations).

Settings in **github.com/donmilorad87/bs_theme → Settings → Secrets and variables → Actions**. Variables: `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `DEPLOY_PATH`, `DB_NAME`, `DB_USER`, `DB_HOST`. Secrets: `SSH_PRIVATE_KEY`, `DB_PASSWORD`, and for the first deploy only `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD`, `WP_ADMIN_EMAIL`. The server's SSH host keys are pinned in `deploy/known_hosts`.

## Quality Gates

Current status (maintained green — break these and CI should fail):

| Gate | Status | Command |
|------|--------|---------|
| PHPCS (WP-VIP-Go + VIPMinimum) | `0 errors / 0 warnings` across ~418 PHP files | `vendor/bin/phpcs` |
| PHPUnit 10 | `563 / 563` passing | `vendor/bin/phpunit` (from theme dir) |
| Vitest | `107 / 107` passing | `cd assets/frontend/vite && npm test` |
| Vite build (all 5 bundles) | Green | `cd assets/*/vite && npm run build` |

PHPUnit tests use WordPress *stubs* (no live WP instance). `tests/bootstrap.php` materializes a minimal stub tree under `/tmp/wp-stub/wp-admin/includes/*.php` so production `require_once ABSPATH . 'wp-admin/...'` statements resolve cleanly during unit runs.

## License

GPLv2 or later.
