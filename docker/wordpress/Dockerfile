FROM wordpress:php8.5-fpm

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
RUN install -d -m 2775 -o www-data -g www-data /var/www/html/wp-content/themes/ct-custom/translations

RUN apt-get update \
    && apt-get install -y --no-install-recommends default-mysql-client git unzip \
    && rm -rf /var/lib/apt/lists/*

RUN curl -O https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
    && chmod +x wp-cli.phar \
    && mv wp-cli.phar /usr/local/bin/wp

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# ── APCu extension ────────────────────────────────────────────────────
RUN pecl install apcu \
    && docker-php-ext-enable apcu

# ── PHP config (OPcache + APCu) ──────────────────────────────────────
COPY conf.d/10-opcache.ini /usr/local/etc/php/conf.d/10-opcache.ini
COPY conf.d/20-uploads.ini /usr/local/etc/php/conf.d/20-uploads.ini
COPY conf.d/99-apcu.ini /usr/local/etc/php/conf.d/99-apcu.ini

# ── Object cache drop-in ──────────────────────────────────────────────
COPY object-cache.php /usr/src/wordpress/wp-content/object-cache.php

COPY entrypoint.sh /usr/local/bin/custom-entrypoint.sh
RUN chmod +x /usr/local/bin/custom-entrypoint.sh

ENTRYPOINT ["custom-entrypoint.sh"]
CMD ["php-fpm"]
