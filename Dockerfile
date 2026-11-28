# =============================================================================
# Randy Donny Blog — FrankenPHP + Laravel Octane
# =============================================================================
# Targets:
# - development: used by docker-compose.yml. The code is bind-mounted and the
#   dependencies are installed by the `setup` service.
# - production (spec INF-2): self-contained image, the code, vendor and built
#   assets baked in. One image runs every role (see docker/production/start.sh):
#     app        Octane on :8000 (plain HTTP, Traefik ends TLS)
#     ssr        Inertia SSR server on :13714
#     queue      queue worker
#     scheduler  Laravel scheduler
#
# Build the production image:
#   docker build --target production -t maxr522/personal-blog:next .
# =============================================================================

# -----------------------------------------------------------------------------
# Base: PHP 8.5 with the extensions every target needs
# -----------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.5-alpine AS base

LABEL maintainer="Mario Randrianomearisoa <ranjamario@gmail.com>"

WORKDIR /app

# PHP extensions:
# - bcmath, intl: numbers and French date/number formatting
# - gd: image processing
# - pdo_pgsql: PostgreSQL driver
# - zip: .docx handling (Word import) and Composer archives
# - pcntl: signal handling required by Octane and queue workers
# - opcache: opcode cache (off in development, on in production)
RUN install-php-extensions \
    bcmath \
    gd \
    intl \
    pdo_pgsql \
    zip \
    pcntl \
    opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# -----------------------------------------------------------------------------
# Development
# -----------------------------------------------------------------------------
FROM base AS development

LABEL description="Randy Donny blog development environment (Laravel + FrankenPHP + Octane)"

# System packages:
# - postgresql-client: psql / pg_dump (debugging, dumps)
# - nodejs, npm: Vite dev server (the Wayfinder plugin calls `php artisan`,
#   so Node and PHP must live in the same image)
# - curl: debugging
RUN apk add --no-cache \
    postgresql-client \
    nodejs \
    npm \
    curl

# OPcache off, errors displayed, 512M memory, 50M uploads
COPY docker/php/dev.ini /usr/local/etc/php/conf.d/zz-app.ini

# Containers run with the host user's UID/GID so generated files (vendor,
# Wayfinder types, logs) stay owned by the developer.
ARG UID=1000
ARG GID=1000

# node_modules is a named volume (Alpine/musl binaries must not be shared with
# the host): create the mount point with the right owner so the volume
# inherits it. Caddy (FrankenPHP) keeps its data and config under /data and
# /config.
RUN mkdir -p /app/node_modules \
    && chown -R "${UID}:${GID}" /app /data /config

# Writable home for the Composer and npm caches
ENV HOME=/tmp

EXPOSE 8000 5173

# The FrankenPHP image checks Caddy's admin endpoint, which only the app
# container would pass (queue, scheduler and vite share this image).
HEALTHCHECK NONE

CMD ["php", "artisan", "octane:start", "--server=frankenphp", "--host=0.0.0.0", "--port=8000", "--watch"]

# -----------------------------------------------------------------------------
# Production build stages
# -----------------------------------------------------------------------------

# PHP dependencies, without the dev packages. The autoloader is dumped once the
# code is copied.
FROM base AS vendor

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --no-autoloader \
    --prefer-dist

# Node dependencies of the SSR server at runtime: only `dependencies`, which
# the SSR bundle imports (React, Inertia, Lucide, ...).
FROM node:24-alpine AS node-runtime

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci --omit=dev --omit=optional

# Client and SSR bundles. The Wayfinder Vite plugin runs `php artisan`, so the
# build needs PHP, the vendor directory and the code.
FROM base AS assets

RUN apk add --no-cache nodejs npm

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY --from=vendor /app/vendor ./vendor
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && npm run build:ssr

# -----------------------------------------------------------------------------
# Production
# -----------------------------------------------------------------------------
FROM base AS production

LABEL description="Randy Donny blog (Laravel + FrankenPHP + Octane), production image"

# - nodejs: runtime of the Inertia SSR server (no npm, no Vite dev server)
# - postgresql-client: pg_dump / psql for the manual backups and the V1 import
# - curl: healthcheck
RUN apk add --no-cache \
    nodejs \
    postgresql-client \
    curl

# OPcache on without timestamp checks, errors logged not displayed, 55M uploads
COPY docker/php/prod.ini /usr/local/etc/php/conf.d/zz-app.ini

COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data --from=node-runtime /app/node_modules ./node_modules
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build
COPY --chown=www-data:www-data --from=assets /app/bootstrap/ssr ./bootstrap/ssr

# The autoloader and the package manifest (without the dev packages). The
# storage directories exist even when the storage volume starts empty.
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && rm /usr/bin/composer \
    && mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache /data /config \
    && chmod +x docker/production/start.sh

# Non-root: port 8000 needs no privilege.
USER www-data

ENV HOME=/tmp

EXPOSE 8000 13714

# Each role has its own check (see the deploy repository); the app answers on /up.
HEALTHCHECK NONE

ENTRYPOINT ["docker/production/start.sh"]
CMD ["app"]
