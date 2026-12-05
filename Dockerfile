# syntax=docker/dockerfile:1

# ---- assets ---------------------------------------------------------------
FROM node:26-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# ---- php dependencies ----------------------------------------------------
# The composer image tracks the newest PHP it happens to ship, not the version this
# application runs on. Copying the binary into the same base image as the runtime keeps the
# platform check in composer.json honest: `composer install` below is resolved against 8.6,
# which is what the application actually executes on.
FROM php:8.6-cli AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
# The composer image ships unzip; the plain CLI image does not, and without it Composer
# refuses every dist archive ("The zip extension and unzip/7z commands are both missing").
RUN apt-get update && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# ---- runtime -------------------------------------------------------------
FROM php:8.6-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx supervisor curl \
        libpq-dev libzip-dev libicu-dev libpng-dev libonig-dev \
    && docker-php-ext-install pdo_pgsql pgsql zip intl gd bcmath \
    && rm -rf /var/lib/apt/lists/* /etc/nginx/sites-enabled/default

WORKDIR /var/www/html

ARG APP_COMMIT=
ARG APP_BUILT_AT=
ENV APP_COMMIT=${APP_COMMIT} \
    APP_BUILT_AT=${APP_BUILT_AT}

COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/99-app.ini

RUN rm -f bootstrap/cache/*.php \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/up || exit 1

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
