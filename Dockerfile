# syntax=docker/dockerfile:1

###############################################
# Stage 1 — Build frontend assets (Vite)
###############################################
FROM node:22-alpine AS frontend

WORKDIR /app

# Install JS dependencies first (better layer caching)
COPY package.json package-lock.json ./
RUN npm ci

# Copy the sources Vite needs and build the production bundle
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build


###############################################
# Stage 2 — Install PHP dependencies (Composer)
###############################################
FROM composer:2 AS vendor

WORKDIR /app

# Install vendor packages without running artisan scripts (no app key / DB yet)
COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-autoloader \
        --prefer-dist \
        --no-interaction \
        --no-progress

# Bring in the full source and build an optimized autoloader
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction


###############################################
# Stage 3 — Runtime image (PHP-FPM)
###############################################
FROM php:8.5-fpm AS app

# Build the PHP extensions, then keep only what they link against at runtime.
# The -dev headers, the phpize toolchain ($PHPIZE_DEPS) and git/unzip/mysql-client are
# not needed by the running app (Composer runs in the vendor stage, backups use the db
# container's mysqldump), so they are purged. That also takes perl with it: perl-base
# is "essential" in Debian and is removed last, after every package script has run.
# Net effect: a smaller image with no perl or wget for scanners such as Inspector to flag.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends nginx supervisor; \
    savedAptMark="$(apt-mark showmanual)"; \
    apt-get install -y --no-install-recommends \
        libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libonig-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring bcmath intl gd zip exif pcntl; \
    apt-mark auto '.*' > /dev/null; \
    apt-mark manual $savedAptMark nginx supervisor > /dev/null; \
    apt-mark auto $PHPIZE_DEPS > /dev/null 2>&1 || true; \
    find /usr/local -type f -executable -o -name '*.so' \
        | xargs -r ldd 2>/dev/null \
        | awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) next; gsub("^/(usr/)?", "", so); print so }' \
        | sort -u \
        | xargs -r dpkg-query --search 2>/dev/null \
        | grep -v '^diversion' \
        | cut -d: -f1 \
        | sort -u \
        | xargs -r apt-mark manual > /dev/null; \
    apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
    rm -rf /var/lib/apt/lists/* /var/cache/apt/*; \
    pkgs="$(dpkg-query -W -f '${Package}\n' | grep -E '^(perl|libperl|perl-modules|libdpkg-perl|wget)' || true)"; \
    if [ -n "$pkgs" ]; then dpkg --purge --force-remove-essential --force-depends $pkgs; fi; \
    php -m | grep -qi pdo_mysql; php -m | grep -qi intl; php -m | grep -qi gd; \
    nginx -v; supervisord --version

# Custom PHP runtime settings + web server / process manager configs
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/supervisor/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

WORKDIR /var/www/html

# Application source + dependencies + built assets
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=frontend --chown=www-data:www-data /app/public/build ./public/build

# Ensure writable runtime directories and drop the stock Nginx vhost
RUN mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache \
    && rm -f /etc/nginx/sites-enabled/default

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Nginx serves the app on port 80; PHP-FPM runs alongside via Supervisor
EXPOSE 80

ENTRYPOINT ["entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
