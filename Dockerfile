# The image that Railway builds from this repository. Three stages: the first installs PHP and its packages, the second
# builds the scripts and the styles, and the last is what runs. Nothing of what is needed only to build stays in it.

# 1. PHP with the extensions that the app uses, and the packages of production.
FROM dunglas/frankenphp:1-php8.5-bookworm AS base

RUN install-php-extensions pdo_pgsql gd intl opcache zip bcmath exif

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-scripts --no-interaction --prefer-dist


# 2. The scripts and the styles. Tailwind reads the templates as text, so it needs every place where a class is written:
# the views, the code of the app and the views of the pagination that come with the framework.
FROM node:24-bookworm-slim AS assets

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY vite.config.js ./
COPY app ./app
COPY resources ./resources
COPY --from=base /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build


# 3. What runs.
FROM base AS runtime

# Production from the start. The log goes to the error output, which is where Railway reads it, and the photos go to the
# bucket and not to the disk of the container, which is lost with each deploy. The key, the database and the keys of the
# bucket are not here: they come from the environment of Railway.
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PLACES_PHOTOS_DISK=s3
# The container is reachable only through the proxy of Railway, which also ends the https: so its word about the visitor is
# believed, and the cookie of the session travels only over https.
ENV SESSION_SECURE_COOKIE=true TRUSTED_PROXIES=*
ENV XDG_CONFIG_HOME=/tmp/caddy/config XDG_DATA_HOME=/tmp/caddy/data

COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-lupaway.ini

COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --no-dev --optimize --no-scripts \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /tmp/caddy/config /tmp/caddy/data \
    && chmod +x docker/start.sh

COPY docker/Caddyfile /etc/caddy/Caddyfile

RUN chown -R www-data:www-data storage bootstrap/cache /tmp/caddy

USER www-data

EXPOSE 8080

CMD ["/app/docker/start.sh"]
