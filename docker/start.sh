#!/bin/sh
# What the container does when it starts: it checks it has what it needs, makes the database ready, and serves.
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY is not set. Set it in the variables of the service." >&2
    exit 1
fi

# If a migration fails the container stops here, the deploy fails and Railway keeps the version that was running.
php artisan migrate --force

# The settings are cached here and not when the image is built, because the environment of Railway is only here.
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# exec: the server takes the place of this script, so the signal that Railway sends to stop reaches it.
exec frankenphp run --config /etc/caddy/Caddyfile --adapter caddyfile
