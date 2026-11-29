# The FPM image also ships the PHP CLI, so one base serves the dev server and production FPM.
FROM php:8.4-fpm-bookworm AS php

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        curl unzip libpq-dev libonig-dev libicu-dev libzip-dev \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev libxml2-dev libcurl4-openssl-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql bcmath mbstring intl zip gd dom simplexml xml xmlreader xmlwriter curl pcntl opcache \
    && rm -rf /var/lib/apt/lists/*
COPY .docker/php.ini /usr/local/etc/php/conf.d/fuat.ini

WORKDIR /app

# Development: source and vendor are mounted by compose.dev.yml; the entrypoint installs dependencies.
FROM php AS dev
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ARG FUAT_UID=1000
ARG FUAT_GID=1000
# www-data's /var/www home is root-owned; Composer and Tinker (psysh) need a writable home.
ENV HOME=/tmp
# The empty vendor volume inherits this mount point's ownership on first use.
RUN groupmod -o -g "$FUAT_GID" www-data \
    && usermod -o -u "$FUAT_UID" -g "$FUAT_GID" www-data \
    && mkdir -p /app/vendor \
    && chown www-data:www-data /app/vendor
USER www-data
EXPOSE 8000
ENTRYPOINT ["sh", "/app/scripts/docker-entrypoint.sh"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

FROM php AS dependencies
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# Production PHP-FPM: root-owned code, writable storage and bootstrap cache only.
FROM php AS fpm
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '[www]\nclear_env = no\n' > /usr/local/etc/php-fpm.d/zz-fuat.conf
COPY --from=dependencies /app /app
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["sh", "/app/scripts/docker-entrypoint.sh"]
CMD ["php-fpm"]

# Production API gateway: only the public web root, PHP runs in the FPM service.
FROM nginx:1.27-alpine AS gateway
COPY .docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY public /app/public
EXPOSE 8000
