ARG PHP_VERSION=8.4

FROM php:${PHP_VERSION}-fpm-alpine AS base

# Helper script that installs PHP extensions and their system libraries
COPY --from=ghcr.io/mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/

# pdo_pgsql = PostgreSQL driver, intl = i18n/formatting, opcache = bytecode cache, zip = Composer
RUN install-php-extensions pdo_pgsql intl opcache zip

COPY .docker/php/security.ini $PHP_INI_DIR/conf.d/zz-security.ini

WORKDIR /app

############################################
# dev: base + development tooling
############################################
FROM base AS dev

# Match the container user to host user
ARG USER_ID=1000
ARG GROUP_ID=1000

RUN apk add --no-cache git unzip \
 && addgroup -g ${GROUP_ID} app \
 && adduser -D -u ${USER_ID} -G app app \
 && mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

USER app

############################################
# build: production dependencies and compiled assets (never shipped as is)
############################################
FROM base AS build

RUN apk add --no-cache git unzip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1

# Dependencies first: this layer is cached until composer.lock changes
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY bin bin
COPY config config
COPY migrations migrations
COPY public public
COPY src src
COPY templates templates
COPY translations translations
COPY assets assets
COPY importmap.php .env ./

# The secret below exists only inside this RUN and is not a real secret.
RUN export APP_SECRET=buildonlydummysecret0123456789abcdef \
 && composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
 && php bin/console assets:install public \
 && php bin/console importmap:install \
 && php bin/console asset-map:compile \
 && php bin/console cache:warmup

# Demo posters: generated here and never committed. To remove them after the demo, delete these three lines.
COPY demo/lib.php demo/posters.php demo/
RUN php demo/posters.php public/uploads/posters

############################################
# prod: Nginx + PHP-FPM in ONE container (Render runs one container per service)
############################################
FROM base AS prod

RUN apk add --no-cache nginx supervisor \
 && addgroup -g 10001 app \
 && adduser -D -u 10001 -G app app \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY .docker/prod/opcache.ini $PHP_INI_DIR/conf.d/zz-opcache.ini
COPY .docker/prod/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-evently.conf
COPY .docker/prod/nginx.conf.template /etc/evently/nginx.conf.template
COPY .docker/prod/supervisord.conf /etc/supervisord.conf
COPY .docker/prod/entrypoint.sh /usr/local/bin/evently-entrypoint
COPY .docker/prod/check-proxies.php /usr/local/share/evently/check-proxies.php

# Only what runs. No tests and no dev tools: they never enter this stage.
COPY --from=build /app/vendor ./vendor
COPY --from=build /app/bin ./bin
COPY --from=build /app/config ./config
COPY --from=build /app/migrations ./migrations
COPY --from=build /app/public ./public
COPY --from=build /app/src ./src
COPY --from=build /app/templates ./templates
COPY --from=build /app/translations ./translations
COPY --from=build /app/composer.json /app/importmap.php /app/.env ./
COPY --from=build --chown=app:app /app/var ./var

# Uploads are written by PHP (user app) and read by Nginx (user nginx).
RUN mkdir -p public/uploads/posters && chown -R app:app public/uploads

# Public release identifier, unique even when Actions rebuilds the same commit.
ARG BUILD_ID=local
RUN printf '%s\n' "$BUILD_ID" > public/build.txt

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    PORT=10000

EXPOSE 10000
ENTRYPOINT ["evently-entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
