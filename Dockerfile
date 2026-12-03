FROM node:24-bookworm-slim AS frontend
WORKDIR /build

COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts && npm rebuild esbuild
COPY vite.config.ts tsconfig.json ./
COPY resources/ resources/
RUN npm run build && test -f public/build/manifest.json

FROM composer:2 AS composer

FROM php:8.4-apache-bookworm
WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends libssl-dev unzip \
    && pecl install mongodb-2.5.7 \
    && docker-php-ext-enable mongodb \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock artisan ./
COPY app/ app/
COPY bootstrap/app.php bootstrap/providers.php bootstrap/
COPY config/ config/
COPY database/ database/
COPY public/.htaccess public/favicon.ico public/index.php public/robots.txt public/
COPY resources/views/ resources/views/
COPY routes/ routes/
COPY --from=frontend /build/public/build/ public/build/

RUN mkdir -p bootstrap/cache storage/app/private storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader \
    && COMPOSER_ALLOW_SUPERUSER=1 composer check-platform-reqs --no-dev \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data bootstrap/cache storage

ENV PORT=10000
RUN a2enmod rewrite \
    && sed -ri 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/; s|DocumentRoot /var/www/html$|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' '<Directory /var/www/html/public>' '    AllowOverride All' '</Directory>' \
        > /etc/apache2/conf-available/studentity.conf \
    && a2enconf studentity \
    && apache2ctl configtest

EXPOSE 10000
