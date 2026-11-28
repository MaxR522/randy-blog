#!/bin/sh
# =============================================================================
# Production entrypoint: one image, one role per container (spec INF-2)
# =============================================================================
# Roles (the container command):
#   app        Octane (FrankenPHP) on :8000, healthcheck on /up
#   ssr        Inertia SSR server on :13714 (INERTIA_SSR_URL points to it)
#   queue      queue worker (mails, newsletter, IndexNow, analytics)
#   scheduler  Laravel scheduler
#   anything else runs as a command, e.g. `php artisan migrate:status`
#
# Migrations run on the app's start only when RUN_MIGRATIONS=true. Leave it off
# until the V1 dump is restored and its migrations are marked as run, or the
# first start would create an empty V2 schema the dump then clashes with.
#
# Volumes: mount storage/app (files written by the scheduler and read by the
# app) and storage/logs. Each container compiles its own caches.
# =============================================================================
set -eu

role="${1:-app}"

case "$role" in
    app)
        if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
            php artisan migrate --force --no-interaction
        fi

        php artisan optimize --no-interaction
        # Workers still running the previous code exit after their current job
        php artisan queue:restart --no-interaction

        exec php artisan octane:start \
            --server=frankenphp \
            --host=0.0.0.0 \
            --port=8000 \
            --workers="${OCTANE_WORKERS:-auto}" \
            --max-requests="${OCTANE_MAX_REQUESTS:-500}"
        ;;
    ssr)
        exec node bootstrap/ssr/app.js
        ;;
    queue)
        php artisan config:cache --no-interaction
        php artisan event:cache --no-interaction

        exec php artisan queue:work \
            --tries=3 \
            --timeout=60 \
            --sleep=3 \
            --max-time=3600
        ;;
    scheduler)
        php artisan config:cache --no-interaction
        php artisan event:cache --no-interaction

        exec php artisan schedule:work
        ;;
    *)
        exec "$@"
        ;;
esac
