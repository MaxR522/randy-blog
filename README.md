# Randy Donny Blog

Personal blog of Randy Donny, published on [randy-donny.com](https://randy-donny.com). French only. This is the V2, rebuilt from scratch (see [the specification](docs/Specification.md)).

## Stack

- PHP 8.5, Laravel 13
- FrankenPHP + Laravel Octane
- Inertia.js v3 + React + TypeScript, server-side rendered public pages
- Tailwind CSS 4, Vite (vite-plus), Laravel Wayfinder
- PostgreSQL 18 (database queue, cache and sessions)
- Pest, Pint, Larastan, `vp check` (oxlint + oxfmt), `tsc`

## Quick start (Docker)

Requirements: Docker with Compose v2. Ports 8000, 5173, 5432, 1025 and 8025 must be free (see [port overrides](docs/Infrastructure.md#36-port-overrides)).

```sh
cp .env.example .env
docker compose run --rm setup                                   # composer install + npm ci
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d
docker compose exec app php artisan migrate
```

| URL                   | Service                           |
| --------------------- | --------------------------------- |
| http://localhost:8000 | Application (FrankenPHP + Octane) |
| http://localhost:5173 | Vite dev server (HMR)             |
| http://localhost:8025 | Mailpit (every email sent in dev) |
| localhost:5432        | PostgreSQL (`randy` / `password`) |

## Common commands

```sh
docker compose exec app php artisan test --compact   # Pest, against PostgreSQL
docker compose exec app vendor/bin/pint --dirty       # PHP code style
docker compose exec app composer types:check          # Larastan
docker compose exec vite npm run check                # lint + format (vite-plus)
docker compose exec vite npm run types:check          # TypeScript
docker compose exec app composer ci:check             # everything CI runs
docker compose logs -f app                            # logs
docker compose exec app sh                            # shell in the app container
```

## Production

### Production image

The `Dockerfile` has two targets: `development` (used by `docker-compose.yml`) and `production` (spec INF-2). The production image is self-contained: the code, the PHP dependencies without the dev packages, the client and SSR bundles and the SSR server's Node packages are baked in. It runs as `www-data`, serves plain HTTP on port 8000 (Traefik ends TLS), and loads `docker/php/prod.ini` (OPcache without timestamp checks, errors logged not displayed, 55 MB uploads).

Build it from the repository root:

```sh
docker build --target production -t maxr522/personal-blog:next .
```

Use the `next` tag (and a version tag such as `2.0.0`) until the cutover: V1's Watchtower pulls `maxr522/personal-blog:latest`, so a V2 image tagged `latest` would replace V1.

### Roles

One image runs every service. The container command picks the role (`docker/production/start.sh`):

| Command     | Runs                                                             | Port  |
| ----------- | ---------------------------------------------------------------- | ----- |
| `app`       | optional migrations, `optimize`, `queue:restart`, Octane         | 8000  |
| `ssr`       | Inertia SSR server (`node bootstrap/ssr/app.js`)                 | 13714 |
| `queue`     | `queue:work` (mails, newsletter, IndexNow, analytics)            |       |
| `scheduler` | `schedule:work`                                                  |       |
| anything    | run as is, e.g. `php artisan migrate:status` or `psql`/`pg_dump` |       |

The app migrates on start only when `RUN_MIGRATIONS=true`. Keep it `false` until the database is ready: on the host, the V1 dump must be restored and its migrations marked as run first, or the first start creates an empty V2 schema that the dump then clashes with.

Give every container a restart policy (`restart: unless-stopped` in Compose): the app's start runs `queue:restart`, which makes running queue workers exit after their current job so they come back on the new code.

Healthcheck of the `app` container: `curl -fsS http://127.0.0.1:8000/up`. The other roles have no HTTP endpoint.

Volumes: mount `/app/storage/app` (files written by the scheduler and read by the app, such as the disposable email domains) and `/app/storage/logs`, shared by the `app`, `queue` and `scheduler` containers. Each container compiles its own config, route and view caches at start.

### Environment

The image holds no `.env`: pass the variables with `--env-file` (or `env_file:` in Compose). Start from `.env.example` and change at least:

| Variable                                | Production value                                                        |
| --------------------------------------- | ----------------------------------------------------------------------- |
| `APP_ENV`, `APP_DEBUG`                  | `production`, `false`                                                   |
| `APP_KEY`                               | `base64:…`, generated once (`php artisan key:generate --show`) and kept |
| `APP_URL`                               | `https://next.randy-donny.com` (preview) or `https://randy-donny.com`   |
| `DB_HOST`, `DB_*`                       | the Postgres service on the Docker network                              |
| `LOG_CHANNEL`, `LOG_LEVEL`              | `stderr` (read with `docker logs`), `warning`                           |
| `SESSION_SECURE_COOKIE`                 | `true`                                                                  |
| `INERTIA_SSR_URL`                       | `http://<ssr container>:13714`                                          |
| `TRUSTED_PROXIES`                       | `*` behind Traefik, as long as port 8000 is never published on the host |
| `RUN_MIGRATIONS`                        | `true` once the database is ready                                       |
| `MAIL_*`                                | Brevo SMTP relay                                                        |
| `CLOUDINARY_URL`, `GEMINI_API_KEY`, GA4 | real values                                                             |
| `BLOG_PREVIEW`, `BLOG_PREVIEW_MAIL_TO`  | `true` and the author's address on the preview; `false` in production   |

With `BLOG_PREVIEW=true` (next.randy-donny.com), the copy runs as production on real data but cannot act on the outside world: no indexing (`robots.txt` disallows everything, `X-Robots-Tag: noindex` everywhere), every email goes to `BLOG_PREVIEW_MAIL_TO` only (none is sent without it), the newsletter send is refused (the test send works), GA4 and IndexNow are off, and Cloudinary uploads go under `next/` while nothing is deleted. Also leave `GOOGLE_ANALYTICS_MEASUREMENT_ID` and `INDEXNOW_KEY` empty there.

### Run the production image locally

To check an image before deploying it. `.env.production` is ignored by git and by the Docker build.

```sh
docker build --target production -t maxr522/personal-blog:next .

cp .env.example .env.production
# Edit .env.production: APP_ENV=production, APP_DEBUG=false, APP_URL=http://localhost:8090,
# APP_KEY (docker compose exec app php artisan key:generate --show), DB_HOST=blog-db,
# DB_DATABASE=randy_blog, DB_USERNAME=randy, DB_PASSWORD=secret, LOG_CHANNEL=stderr,
# INERTIA_SSR_URL=http://blog-ssr:13714, TRUSTED_PROXIES=*, RUN_MIGRATIONS=true,
# BLOG_PREVIEW=true, BLOG_PREVIEW_MAIL_TO=<your address>, MAIL_HOST=<a mail catcher or empty>

docker network create blog-prod

docker run -d --restart unless-stopped --name blog-db --network blog-prod \
  -e POSTGRES_USER=randy -e POSTGRES_PASSWORD=secret -e POSTGRES_DB=randy_blog \
  -v blog_db:/var/lib/postgresql postgres:18-alpine

docker run -d --restart unless-stopped --name blog-ssr --network blog-prod --env-file .env.production \
  maxr522/personal-blog:next ssr

docker run -d --restart unless-stopped --name blog-app --network blog-prod --env-file .env.production \
  -v blog_storage_app:/app/storage/app -v blog_logs:/app/storage/logs \
  -p 8090:8000 maxr522/personal-blog:next app

docker run -d --restart unless-stopped --name blog-queue --network blog-prod --env-file .env.production \
  -v blog_storage_app:/app/storage/app -v blog_logs:/app/storage/logs \
  maxr522/personal-blog:next queue

docker run -d --restart unless-stopped --name blog-scheduler --network blog-prod --env-file .env.production \
  -v blog_storage_app:/app/storage/app -v blog_logs:/app/storage/logs \
  maxr522/personal-blog:next scheduler
```

Then check `http://localhost:8090/up` (200), the home page (server-rendered HTML with a `<title>`), `http://localhost:8090/robots.txt` and `docker logs blog-app`. One-off commands run in a throwaway container: `docker run --rm --network blog-prod --env-file .env.production maxr522/personal-blog:next php artisan schedule:list`.

Clean up:

```sh
docker rm -f blog-app blog-ssr blog-queue blog-scheduler blog-db
docker network rm blog-prod
docker volume rm blog_db blog_storage_app blog_logs
```

On the host, the same services are declared in the deploy repository's Compose file (`blog-v2`, `blog-v2-ssr`, `blog-v2-queue`, `blog-v2-scheduler`, `db-v2`), behind Traefik.

### SEO checklist for the production launch

Details in [SEO and accessibility](docs/seo-accessibility.md), Part A.

1. Set `APP_ENV=production` and `APP_URL=https://randy-donny.com` (bare domain, `https`): canonical URLs, the sitemap, the feeds and the structured data are built from it.
2. Leave `SEO_INDEXABLE` unset: production is indexable by default. Never set it to `true` on a public staging copy; set it to `false` only to close production to crawlers (maintenance).
3. Set `INDEXNOW_KEY` (8 to 128 letters, digits or dashes, e.g. `openssl rand -hex 16`), so new and changed articles are announced to Bing and the other IndexNow engines.
4. Run the queue worker and the scheduler (`schedule:run` every minute): IndexNow pings are queued, and `seo:ping-scheduled-articles` announces scheduled articles every 15 minutes.
5. Web server: redirect `http` to `https` (the app redirects `www.` and trailing slashes itself, but not the scheme), and let `/robots.txt` reach the app (there is no static file in `public/`).
6. Check `https://randy-donny.com/robots.txt` (no `Disallow: /` line), `/sitemap.xml`, `/feed.xml` and `/llms.txt`, and that pages carry no `X-Robots-Tag` header except under `/admin`.
7. Verify the domain in Google Search Console and Bing Webmaster Tools (DNS TXT record) and submit `https://randy-donny.com/sitemap.xml` to both.
8. Test one article in Google's Rich Results Test and in the Facebook Sharing Debugger / LinkedIn Post Inspector; run Lighthouse on home, article and author pages (target SEO 100).
9. Before switching DNS from V1, crawl every V1 article URL and check that each returns 200 or a single 301 on V2 (SEO-MON-3).

To run a Lighthouse SEO audit on a local copy, add `SEO_INDEXABLE=true` to `.env`, restart the app (`docker compose restart app`), and remove the line afterwards: without it, a non-production copy blocks indexing on purpose.

## Documentation

- [Specification](docs/Specification.md): product and technical specification of the V2.
- [Infrastructure](docs/Infrastructure.md): Docker image, development configuration, environment variables, CI, troubleshooting.
