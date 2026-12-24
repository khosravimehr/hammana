#!/bin/sh
# Roles: app (PHP-FPM), worker (queue), scheduler (Laravel scheduler), or any artisan/shell command.
set -e
cd /var/www/zaryab

# The storage volume starts empty: recreate Laravel's folders.
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/photos
chown -R www-data:www-data storage bootstrap/cache

as_app() { su-exec www-data "$@"; }

case "$1" in
    app)
        as_app php artisan optimize
        exec php-fpm
        ;;
    worker)
        as_app php artisan optimize
        exec su-exec www-data php artisan queue:work database --sleep=3 --tries=4 --backoff=10 --max-time=3600 --memory=256
        ;;
    scheduler)
        as_app php artisan optimize
        exec su-exec www-data php artisan schedule:work
        ;;
    *)
        exec su-exec www-data "$@"
        ;;
esac
