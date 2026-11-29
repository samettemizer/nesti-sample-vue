#!/bin/sh
set -eu

cd /app
# The repository package does not invalidate its cache through optimize:clear;
# stale config/route caches must not survive a switch between environments.
rm -f bootstrap/cache/domain_repository_binds.php bootstrap/cache/config.php bootstrap/cache/routes-v7.php

if command -v composer >/dev/null; then
    # Development: sync the vendor volume with composer.lock; post-autoload-dump runs package discovery.
    composer install --no-interaction --no-progress
else
    php artisan package:discover --ansi
fi

exec "$@"
