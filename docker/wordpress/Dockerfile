# PHP 8.6; the WordPress version still floats with the tag.
FROM wordpress:php8.6-fpm

# ── Match www-data UID/GID to the host user so bind-mount files are
#    writable by both PHP-FPM and the host without permission drift. ──
ARG HOST_UID=1000
ARG HOST_GID=1000
ENV HOST_UID=${HOST_UID}
ENV HOST_GID=${HOST_GID}

RUN groupmod -g ${HOST_GID} www-data 2>/dev/null || true \
    && usermod -u ${HOST_UID} -g ${HOST_GID} www-data 2>/dev/null || true \
    && find /var/www -user 33 -exec chown -h ${HOST_UID}:${HOST_GID} {} + 2>/dev/null || true

# Ensure translations directory exists and is writable for www-data.
RUN install -d -m 2775 -o www-data -g www-data /var/www/html/wp-content/themes/blazing-sun/translations

RUN apt-get update \
    && apt-get install -y --no-install-recommends default-mysql-client git unzip redis-tools libtool \
    && rm -rf /var/lib/apt/lists/*

RUN curl -O https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
    && chmod +x wp-cli.phar \
    && mv wp-cli.phar /usr/local/bin/wp

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# ── APCu extension ────────────────────────────────────────────────────
# PHP 8.6 images ship without pecl; PIE (github.com/php/pie) is its replacement and enables the extension itself.
# shortcut: the releases of apcu, redis and memcached do not compile on PHP 8.6.0 yet, so each falls back to its development branch; drop the fallbacks once the releases build.
RUN curl -fsSL -o /usr/local/bin/pie https://github.com/php/pie/releases/latest/download/pie.phar \
    && chmod +x /usr/local/bin/pie \
    && (pie install apcu/apcu || pie install apcu/apcu:dev-master)

# ── Redis extension (phpredis) ────────────────────────────────────────
# Powers the L2 layer of the tiered object cache and the REST API cache.
RUN pie install phpredis/phpredis || pie install phpredis/phpredis:dev-develop

# ── Memcached extension ───────────────────────────────────────────────
# Optional object-cache backend (WORDPRESS_CACHE_BACKEND=memcached).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libmemcached-dev zlib1g-dev libssl-dev \
    && rm -rf /var/lib/apt/lists/* \
    && (pie install php-memcached/php-memcached || pie install php-memcached/php-memcached:dev-master)

# ── PHP config (OPcache + APCu + Redis defaults) ──────────────────────
COPY conf.d/10-opcache.ini /usr/local/etc/php/conf.d/10-opcache.ini
COPY conf.d/20-uploads.ini /usr/local/etc/php/conf.d/20-uploads.ini
COPY conf.d/99-apcu.ini /usr/local/etc/php/conf.d/99-apcu.ini
COPY conf.d/30-redis.ini /usr/local/etc/php/conf.d/30-redis.ini

# ── Object cache drop-in ──────────────────────────────────────────────
COPY object-cache.php /usr/src/wordpress/wp-content/object-cache.php

COPY entrypoint.sh /usr/local/bin/custom-entrypoint.sh
RUN chmod +x /usr/local/bin/custom-entrypoint.sh

ENTRYPOINT ["custom-entrypoint.sh"]
CMD ["php-fpm"]
