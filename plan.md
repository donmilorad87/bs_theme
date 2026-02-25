# Plan: Full-Page Static HTML Cache System

## Overview

Build a static HTML page cache that bypasses WordPress entirely. Nginx serves pre-generated HTML files directly for GET requests to public pages. WordPress REST API endpoints remain live for forms, auth, and dynamic content. Admin pages always go through WordPress.

## Architecture

```
Browser GET /en/about
  → Nginx checks: /var/www/html/wp-content/cache/html-pages/en/about/index.html
  → EXISTS? Serve static HTML (zero PHP)
  → NOT EXISTS? Fall through to WordPress normally

Browser GET /wp-admin/* or /wp-login.php or POST requests
  → Always go to WordPress (no cache check)

Browser GET /wp-json/*
  → Always go to WordPress (REST API stays live for JS hydration)
```

### Marker File Approach
- When enabled: a marker file `wp-content/cache/html-pages/.enabled` exists
- Nginx `try_files` checks for this marker + the cached HTML file
- When disabled: marker file deleted + all HTML files purged

---

## Phase 1: Static Page Generator (PHP Backend)

### File: `wp-content/themes/ct-custom/src/Optimization/StaticPageCache.php` (NEW)

A new class with these responsibilities:

**Methods:**
1. `boot()` — Hook into `save_post`, `delete_post`, `trashed_post` for auto-invalidation
2. `generate_all_pages()` — Visit all published pages via `wp_remote_get()` (anonymous, no cookies), save HTML response to mirrored folder structure
3. `generate_single_page( $url )` — Fetch one URL and save its HTML
4. `clear_all()` — Recursively delete the entire `html-pages/` cache directory
5. `clear_single( $post_id )` — Delete cached HTML for a specific post + homepage
6. `enable()` — Create `.enabled` marker file
7. `disable()` — Delete `.enabled` marker file + call `clear_all()`
8. `is_enabled()` — Check if marker file exists

**Cache directory structure:**
```
wp-content/cache/html-pages/
  .enabled                    ← marker file (presence = Nginx serves cache)
  index.html                  ← homepage
  en/
    about/
      index.html
    contact/
      index.html
  sr/
    about/
      index.html
  sample-page/
    index.html
```

**URL-to-path conversion:**
- Parse URL, extract path component
- Strip leading/trailing slashes
- Create nested directories
- Save as `index.html` in the leaf directory
- Homepage (`/`) → `index.html` at cache root

**Auto-invalidation hooks (save_post/delete_post):**
- Get the post's permalink → convert to cache path → delete that file
- Also delete homepage cache (since it may list the post)
- Only runs if static cache is enabled

---

## Phase 2: Admin UI (Optimization Settings)

### File: `wp-content/themes/ct-custom/template-admin/partials/optimization-settings.php` (MODIFY)

Add a new section **between** "Cache Prewarmer" and "Debug Monitor":

```
─── Static HTML Cache ───
[Toggle] Enable Static HTML Cache
  Hint: "Serves pre-generated HTML pages directly from Nginx, bypassing WordPress completely for maximum speed."

[Button] Generate Static Pages
  Status: "Generated 47 pages in 12.3s"

[Button] Purge All Static Pages
  Status: "All static pages removed."

When disabled: "Static HTML cache is disabled. All pages are served through WordPress."
When enabled but no pages: "Static HTML cache is enabled but no pages have been generated yet. Click 'Generate Static Pages'."
```

**New options:**
- `bs_optimize_static_html_enabled` — `'0'` or `'1'`

### File: `wp-content/themes/ct-custom/src/Theme/ThemeSettings.php` (MODIFY)

Add two new AJAX handlers:

1. **`admin_generate_static_pages`**
   - Nonce: `admin_generate_static_pages_nonce`
   - Calls `StaticPageCache::generate_all_pages()`
   - Returns: `{ pages_generated: N, message: "..." }`

2. **`admin_purge_static_pages`**
   - Nonce: `admin_purge_static_pages_nonce`
   - Calls `StaticPageCache::clear_all()`
   - Returns: `{ message: "All static pages removed." }`

3. **Modify `admin_save_optimization_settings`**
   - Parse `static_html_enabled` from payload
   - Save to `bs_optimize_static_html_enabled`
   - On enable: call `StaticPageCache::enable()`
   - On disable: call `StaticPageCache::disable()` (deletes marker + all files)

Register AJAX hooks in `register_ajax_actions()`:
```php
add_action( 'wp_ajax_admin_generate_static_pages', ... );
add_action( 'wp_ajax_admin_purge_static_pages', ... );
```

### File: `wp-content/themes/ct-custom/assets/backend/js/admin-extra.js` (MODIFY)

In `initOptimizationSettings()`:
- Add selectors: `#bs_optimize_static_html_enabled`, `#bs_static_generate`, `#bs_static_purge`
- Add `static_html_enabled` to save payload
- Add click handlers for generate/purge buttons with AJAX calls
- Toggle visibility of generate/purge buttons based on enabled state

---

## Phase 3: Nginx Configuration

### File: `docker/nginx/default.conf` (MODIFY)

Replace the `location /` block:

```nginx
# ── Static HTML page cache ────────────────────────────────────
# Serves pre-generated HTML when the cache is enabled.
# Skipped for: logged-in users via cookie, POST requests, admin/API paths.
# Falls through to WordPress when no cached file exists.

set $skip_cache 0;

# Skip for POST requests
if ($request_method != GET) {
    set $skip_cache 1;
}

# Skip for admin, login, cron, REST API
if ($request_uri ~* "^/(wp-admin|wp-login\.php|wp-cron\.php|wp-json|xmlrpc\.php)") {
    set $skip_cache 1;
}

# Skip for query strings (search, pagination params, etc.)
if ($is_args) {
    set $skip_cache 1;
}

location / {
    # Try static HTML cache first (only for GET, non-admin, non-API)
    set $cache_file "";
    if ($skip_cache = 0) {
        set $cache_file /wp-content/cache/html-pages$uri/index.html;
    }

    # For root path, try /wp-content/cache/html-pages/index.html
    # For /en/about/, try /wp-content/cache/html-pages/en/about/index.html
    # The .enabled marker must exist for the cache dir to have files

    try_files $cache_file $uri $uri/ /index.php?$args;
}
```

**Key behaviors:**
- GET requests to public pages → check for cached HTML first
- POST, wp-admin, wp-login.php, wp-json, wp-cron → always WordPress
- Query strings → always WordPress (search, pagination)
- If cached file doesn't exist → falls through to WordPress normally

---

## Phase 4: Auto-Invalidation

### In `StaticPageCache.php`:

**Hooks registered in `boot()`:**
```php
add_action( 'save_post',    [ self, 'on_post_save' ], 10, 2 );
add_action( 'delete_post',  [ self, 'on_post_delete' ] );
add_action( 'trashed_post', [ self, 'on_post_delete' ] );
```

**`on_post_save( $post_id, $post )`:**
1. Bail if static cache not enabled
2. Bail if post status is not `publish`
3. Bail if autosave or revision
4. Delete cached HTML for this post's permalink
5. Delete homepage cache
6. Re-generate the single page + homepage

**`on_post_delete( $post_id )`:**
1. Bail if static cache not enabled
2. Delete cached HTML for this post's permalink
3. Delete homepage cache
4. Re-generate homepage only

---

## Phase 5: Theme functions.php Boot

### File: `wp-content/themes/ct-custom/functions.php` (MODIFY)

Add boot call alongside existing services:
```php
BSCustom\Optimization\StaticPageCache::boot();
```

---

## Implementation Order

1. **StaticPageCache.php** — Core class (generate, clear, enable/disable, auto-invalidation)
2. **ThemeSettings.php** — AJAX handlers + save handler modifications
3. **optimization-settings.php** — Admin UI toggle + buttons
4. **admin-extra.js** — JavaScript for toggle/buttons/AJAX
5. **default.conf** — Nginx try_files for static HTML
6. **functions.php** — Boot the new class

---

## File Summary

| File | Action | Description |
|------|--------|-------------|
| `src/Optimization/StaticPageCache.php` | CREATE | Core static page generation, caching, invalidation |
| `src/Theme/ThemeSettings.php` | MODIFY | Add AJAX handlers, modify save handler |
| `template-admin/partials/optimization-settings.php` | MODIFY | Add toggle + generate/purge buttons |
| `assets/backend/js/admin-extra.js` | MODIFY | JS for new UI elements |
| `docker/nginx/default.conf` | MODIFY | Add try_files for static HTML |
| `functions.php` | MODIFY | Boot StaticPageCache |

---

## Edge Cases & Safety

- **Trailing slashes**: Nginx normalizes paths; cached files use `uri/index.html` pattern
- **404 pages**: Not cached; WordPress handles them normally
- **Sitemap XML**: Not cached (served by WordPress template_redirect)
- **RSS feeds**: Not cached (query var based)
- **Concurrent generation**: Button disables during generation to prevent double-runs
- **Disk space**: Only published pages cached; `clear_all()` is recursive delete with bounded depth
- **Permissions**: Cache dir created with WordPress filesystem functions
- **Max pages**: Bounded to 500 (same as prewarm) to prevent runaway crawling
