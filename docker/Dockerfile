# hammana container image (optional deployment, docs/DEPLOYMENT.md §12).
# Targets: "app" (PHP-FPM, also used for the worker and scheduler) and "web" (Caddy with HTTPS).

# --- Front-end assets ---
FROM node:20-alpine AS assets
WORKDIR /build
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY public ./public
RUN npm run build

# --- PHP dependencies ---
FROM composer:2 AS vendor
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# --- Application (PHP-FPM) ---
FROM php:8.3-fpm-alpine AS app
RUN apk add --no-cache icu-libs libpng libjpeg-turbo libwebp freetype libzip su-exec \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev libzip-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl gd bcmath opcache pcntl \
 && apk del .build
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY deploy/php/99-zaryab.ini /usr/local/etc/php/conf.d/99-zaryab.ini
RUN { echo '[www]'; echo 'pm.max_children = 16'; echo 'php_admin_value[upload_max_filesize] = 12M'; echo 'php_admin_value[post_max_size] = 14M'; } > /usr/local/etc/php-fpm.d/zz-zaryab.conf

WORKDIR /var/www/zaryab
COPY --from=vendor /build/vendor ./vendor
COPY . .
COPY --from=assets /build/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
 && rm -rf node_modules \
 && chown -R www-data:www-data storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/zaryab-entrypoint
RUN chmod +x /usr/local/bin/zaryab-entrypoint
ENTRYPOINT ["zaryab-entrypoint"]
CMD ["app"]

# --- Web server: static files + HTTPS (Let's Encrypt) in front of PHP-FPM ---
FROM caddy:2.8-alpine AS web
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY --from=app /var/www/zaryab/public /var/www/zaryab/public
