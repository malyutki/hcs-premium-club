#!/bin/sh
set -eu
umask 027
if [ "${APP_ENV:-}" != production ] || [ "${APP_DEBUG:-false}" != false ]; then
    echo 'Production containers require APP_ENV=production and APP_DEBUG=false.' >&2
    exit 1
fi
: "${APP_KEY:?APP_KEY must be set and remain stable between releases}"
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
# Caches are local to each container, never shared with another release/process.
php artisan config:cache --no-ansi
php artisan route:cache --no-ansi
php artisan view:cache --no-ansi
exec docker-php-entrypoint "$@"
