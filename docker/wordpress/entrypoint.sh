#!/bin/bash
set -e

WP_PATH="/var/www/html"

sync_user_ids() {
    local uid="${HOST_UID:-1000}"
    local gid="${HOST_GID:-1000}"

    groupmod -g "${gid}" www-data 2>/dev/null || true
    usermod -u "${uid}" -g "${gid}" www-data 2>/dev/null || true
}

wait_for_wordpress() {
    local attempt=0
    local max_attempts=60

    echo "[entrypoint] Waiting for WordPress files..."
    while [ ! -f "${WP_PATH}/wp-includes/version.php" ] && [ $attempt -lt $max_attempts ]; do
        sleep 2
        attempt=$((attempt + 1))
    done

    attempt=0
    echo "[entrypoint] Waiting for wp-config.php..."
    while [ ! -f "${WP_PATH}/wp-config.php" ] && [ $attempt -lt $max_attempts ]; do
        sleep 2
        attempt=$((attempt + 1))
    done
}

wait_for_database() {
    local attempt=0
    local max_attempts=30

    echo "[entrypoint] Waiting for database connection..."
    while [ $attempt -lt $max_attempts ]; do
        if wp db query "SELECT 1" --allow-root --path="${WP_PATH}" >/dev/null 2>&1; then
            echo "[entrypoint] Database is ready."
            return 0
        fi
        attempt=$((attempt + 1))
        sleep 2
    done

    echo "[entrypoint] ERROR: Database not reachable after ${max_attempts} attempts."
    return 1
}

configure_wp() {
    echo "[entrypoint] Setting WP constants in wp-config.php..."
    wp config set WP_HOME "${LOCALE_URL}" --allow-root --path="${WP_PATH}"
    wp config set WP_SITEURL "${LOCALE_URL}" --allow-root --path="${WP_PATH}"
    # Debug mode is opt-in (WP_DEBUG=true in .env); never on by default.
    wp config set WP_DEBUG "${WP_DEBUG:-false}" --raw --allow-root --path="${WP_PATH}"
    wp config set WP_DEBUG_LOG "${WP_DEBUG:-false}" --raw --allow-root --path="${WP_PATH}"
    wp config set WP_CACHE true --raw --allow-root --path="${WP_PATH}"
    wp config set WP_CACHE_KEY_SALT "bs_$(hostname)_" --allow-root --path="${WP_PATH}"
}

install_object_cache() {
    local src="/usr/src/wordpress/wp-content/object-cache.php"
    local dest="${WP_PATH}/wp-content/object-cache.php"

    # Also replaces an outdated copy: wp-content lives in a volume, so a
    # drop-in installed by an older image would otherwise stay forever.
    if [ -f "$src" ] && ! cmp -s "$src" "$dest"; then
        echo "[entrypoint] Installing object-cache.php drop-in..."
        cp "$src" "$dest"
        chown www-data:www-data "$dest"
        chmod 664 "$dest"
    fi
}

install_wp_core() {
    if wp core is-installed --allow-root --path="${WP_PATH}" 2>/dev/null; then
        echo "[entrypoint] WordPress already installed, updating URLs..."
        wp option update siteurl "${LOCALE_URL}" --allow-root --path="${WP_PATH}"
        wp option update home "${LOCALE_URL}" --allow-root --path="${WP_PATH}"
        return 0
    fi

    echo "[entrypoint] Installing WordPress core..."
    wp core install \
        --url="${LOCALE_URL}" \
        --title="${WP_TITLE}" \
        --admin_user="${WP_ADMIN_USER}" \
        --admin_password="${WP_ADMIN_PASSWORD}" \
        --admin_email="${WP_ADMIN_EMAIL}" \
        --skip-email \
        --allow-root \
        --path="${WP_PATH}"
}

install_theme() {
    if wp theme is-installed blazing-sun --allow-root --path="${WP_PATH}" 2>/dev/null; then
        echo "[entrypoint] Blazing Sun theme found, activating..."
        wp theme activate blazing-sun --allow-root --path="${WP_PATH}"
        return 0
    fi

    echo "[entrypoint] Blazing Sun theme not found, falling back to twentytwentyfive..."
    if wp theme is-installed twentytwentyfive --allow-root --path="${WP_PATH}" 2>/dev/null; then
        echo "[entrypoint] Theme twentytwentyfive already installed, activating..."
        wp theme activate twentytwentyfive --allow-root --path="${WP_PATH}"
        return 0
    fi

    echo "[entrypoint] Installing default theme..."
    wp theme install twentytwentyfive --activate --allow-root --path="${WP_PATH}"
}

install_plugins() {
    echo "[entrypoint] Installing and activating wordpress plugins..."
    #wp plugin install contact-form-7 --activate --allow-root --path="${WP_PATH}"
    echo "[entrypoint] Plugins ready."
}

fix_permissions() {
    echo "[entrypoint] Fixing wp-content permissions..."
    mkdir -p "${WP_PATH}/wp-content/uploads"
    mkdir -p "${WP_PATH}/wp-content/plugins"
    mkdir -p "${WP_PATH}/wp-content/themes"
    mkdir -p "${WP_PATH}/wp-content/upgrade"
    mkdir -p "${WP_PATH}/wp-content/themes/blazing-sun/assets/fonts"
    mkdir -p "${WP_PATH}/wp-content/themes/blazing-sun/translations"

    # With HOST_UID matching www-data, chown is mainly to align any
    # stale volume files from older builds.
    chown -R www-data:www-data "${WP_PATH}/wp-content"
    # vendor/ and node_modules/ are skipped: chmod 664 strips the execute bit
    # from their bin scripts (vite, phpunit, ...) on the host bind mount.
    find "${WP_PATH}/wp-content" \( -name node_modules -o -name vendor \) -prune -o -type d -exec chmod 775 {} +
    find "${WP_PATH}/wp-content" \( -name node_modules -o -name vendor \) -prune -o -type f -exec chmod 664 {} +

    # Writable directories: PHP-FPM (www-data) must write here.
    # SGID ensures new files inherit the group.
    local writable_dirs="
        ${WP_PATH}/wp-content/themes/blazing-sun/translations
        ${WP_PATH}/wp-content/themes/blazing-sun/assets/fonts
        ${WP_PATH}/wp-content/uploads
    "
    for dir in $writable_dirs; do
        if [ -d "$dir" ]; then
            chown -R www-data:www-data "$dir"
            chmod 2775 "$dir"
            find "$dir" -type f -exec chmod 664 {} \;
        fi
    done

    echo "[entrypoint] Permissions fixed."
}

install_composer_deps() {
    local theme_dir="${WP_PATH}/wp-content/themes/blazing-sun"

    if [ ! -f "${theme_dir}/composer.json" ]; then
        echo "[entrypoint] No composer.json in theme, skipping Composer install."
        return 0
    fi

    echo "[entrypoint] Installing Composer dependencies in theme..."
    # Dev packages stay installed: the theme folder is a bind mount shared with
    # the host, and --no-dev would delete PHPUnit from it on every start.
    composer install --no-interaction --working-dir="${theme_dir}" 2>&1
    echo "[entrypoint] Composer dependencies installed."
}

write_stack_versions_log() {
    local log="/var/log/bs-stack-versions.log"
    {
        echo "─── Blazing Sun stack — $(date -u +'%Y-%m-%dT%H:%M:%SZ') ───"
        echo "PHP:      $(php -v | head -1)"
        echo "WP-CLI:   $(wp --version --allow-root --path="${WP_PATH}" 2>/dev/null | head -1)"
        echo "WP core:  $(wp core version --allow-root --path="${WP_PATH}" 2>/dev/null || echo 'unknown')"
        echo "APCu:     $(php -r 'echo phpversion("apcu") ?: "missing";')"
        echo "Redis:    $(php -r 'echo phpversion("redis") ?: "missing";')"
        echo "Cache:    ${WORDPRESS_CACHE_BACKEND:-apcu}"
        echo ""
    } >> "$log" 2>/dev/null || true
    echo "[entrypoint] Stack version banner written to $log"
}

setup_wordpress() {
    sync_user_ids
    wait_for_wordpress
    fix_permissions
    install_object_cache
    wait_for_database
    configure_wp
    install_wp_core
    install_theme
    install_composer_deps
    install_plugins
    fix_permissions
    write_stack_versions_log
    echo "[entrypoint] WordPress setup complete!"
}

# Run setup in background so php-fpm can start immediately
setup_wordpress &

# Hand off to the original WordPress entrypoint
exec docker-entrypoint.sh "$@"
