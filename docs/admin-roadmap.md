# Admin implementation roadmap

The admin design is on the canvas, page « Administration »: https://claude.ai/artifact/QJJkKbFxwYVEUXE2g3ZGYZ. The behaviour is in `docs/Specification.md` §5. Each session below is sized to fit one context window. Work through them in order: take the first session with an open box.

## Session rules

- Start each session with `/clear`, then read only this roadmap, the listed spec sections and the listed boards. Boards are 15–30 KB each, so never load the whole canvas (Artifact `read` with `path`, for example `project/Admin-Articles.dc.html`).
- Copy comes from the spec and the boards. The canvas wins on visuals, the spec on behaviour.
- Reuse the tokens from `resources/css/theme.css`. Do not restyle public pages.
- Dependencies listed under a session need the user's approval at its start. Open decisions are asked at the start of that session, with the recommendation given.
- Each session ends with Pest tests for its behaviour, `vendor/bin/pint --dirty --format agent`, `npm run check`, `npm run tailwind:canonical`, a browser check at 360 and 1440 against the boards, and its boxes ticked here.

## Foundation

### 1. Auth and admin shell

Spec §5.1, §5.6.3, §7.7. Boards: `Admin-Connexion`, `Admin-Connexion-360`, section 1 of `Admin-Composants`.

Dependency: `laravel/fortify`, because its `two_factor_*` columns match spec §7.3.2 and it also serves session 8. Decided (Q10): guests get the public 404 on `/admin/*`, and `/admin` is not listed in `robots.txt`. Fortify's routes are ignored and redefined in `routes/admin.php`.

- [x] Login, logout, « Se souvenir de moi », rate limit, session lifetimes (`/admin/connexion`)
- [x] Forgotten password and reset (`/admin/mot-de-passe-oublie`, `/admin/reinitialisation/{token}`, card added to the canvas)
- [x] `/admin` route group and guard; `/admin` redirected to `/admin/articles` until session 13; `NoIndexHeader` already covers noindex
- [x] Admin pages excluded from SSR (NFR-PERF-1)
- [x] Admin layout: sidebar expanded, collapsed and remembered, sticky top bar, mobile drawer with focus trap, placeholder page
- [x] `User` fixes from spec §7.3.2 (`articles()` relation, `SoftDeletes`)

### 2. Categories and list primitives

Spec §5.1, §5.4. Boards: `Admin-Categories`, `Admin-Categories-360`, sections 2–9 of `Admin-Composants`.

- [x] Handle the 419 of an expired form with a flash message, instead of Laravel's default page
- [x] Primitives: status badge (input done in session 1: `components/admin/text-field.tsx`), data table with mobile cards, search bound to `?q=`, pagination bound to `?page=`, empty state
- [x] Primitives: modal (full screen on phone), confirm modal, flash toasts
- [x] Categories CRUD, sort, usage count, delete with the count message
- [x] Migration: partial unique indexes `WHERE deleted_at IS NULL`, unique `article_categories`
- [x] `Category::articles()` keys fix, if still swapped

## Articles

### 3. Articles list and status workflow

Spec §5.3.1, §5.3.5. Boards: `Admin-Articles`, `Admin-Articles-360`.

Decided: « À la une » dropped, since nothing public reads `is_featured` (column kept, unused). Preview at `/admin/articles/{id}/apercu`.

- [x] List: sort, status filter, row actions menu (bottom sheet on phone), « Aperçu »
- [x] Actions: publish, archive, soft delete drafts, first-publication date only (Q9); featured article dropped
- [x] Preview route and `PreviewBanner` for the logged-in author (`Seo` already has the noindex case)
- [x] Check that `ArticleObserver` covers these status changes

### 4. Media and TinyMCE

Spec §5.3.4, §7.5, Appendix B. Reference: `personal-blog-2/resources/js/components/admin/TinyMCEEditor.tsx` and `ImageUploader.tsx`.

Dependencies: `tinymce` and `@tinymce/tinymce-react` (Q2, recommended self-hosted GPL), Cloudinary SDK or signed HTTP.

- [x] Authenticated Cloudinary upload service and endpoint, folders, delete on replace, with feature tests on the endpoint (signed HTTP, no SDK; uploads capped at 2400 px with `q_auto:good`, body images served with `f_auto,q_auto` and `srcset`)
- [x] `ImageUploader` component (covers and avatar upload on save, through `Cloudinary::replace`)
- [x] TinyMCE component with `full`, `minimal` and `newsletter` configs, French UI, block formats, « Encadré » style, `content_css` from the theme, mobile mode
- [x] Editor page shell at `/admin/articles/nouveau` (title, chapô, cover, credit, content; no saving yet), completed in session 5

### 5. Article editor

Spec §5.3.2, §5.3.5, rules B5/B6 of `docs/seo-accessibility.md`. Boards: `Admin-Article-Editeur`, `Admin-Article-Editeur-360`.

- [x] Create and edit (replace the `admin.articles.create` / `edit` placeholder routes), fields ADM-ART-20…27, state-dependent header actions, sticky mobile bar
- [x] Validation: a draft needs only the title (Q8), publishing needs every field
- [x] Save through `ArticleHtml::sanitize`, compute `raw_content` and `read_duration`, keep the author on edit
- [x] Category multi-select with inline create
- [x] Slug frozen after publication, `article_slug_redirects` migration, 301 from the public route (ADM-ART-64)
- [x] Unsaved-changes warning, 30 s browser autosave with restore (the picked cover file is not kept by the autosave)

## Account

### 6. Profile tab

Spec §5.6.1. Boards: `Admin-Compte-Profil`, `Admin-Compte-Profil-360`.

- [x] One-field-at-a-time inline editing (unsaved-changes guard moved to `lib/unsaved-changes.ts`; « Sécurité » tab is a placeholder until session 7)
- [x] Avatar with square crop and credit (custom cropper, no dependency, 800 px JPEG upload)
- [x] Display name, biography (TinyMCE `minimal`)
- [x] Login email change with password and confirmation link (signed 60 min URL, no column; the old address is notified)

### 7. Security tab, without 2FA

Spec §5.6.2 (ADM-SEC-1, 2, 3, 5, 6, 7). Boards: `Admin-Compte-Securite`, `Admin-Compte-Securite-360`.

Decided (2026-11-11): Q6 recovery phone stored only; user agent parsed in-house (`App\Support\UserAgent`); « Lieu approximatif » dropped (no GeoIP, removed from the boards); security alerts queued, so production needs a queue worker.

- [x] Password change with rules and logout of other sessions
- [x] Recovery email, a second address that must differ from the login email, with verification link; recovery phone
- [x] Send the reset link to the recovery email too, and restore the board wording on the forgotten password page (ADM-AUTH-2)
- [x] Connected devices from `sessions`, per-device and global logout
- [x] `login_events` migration and login history
- [x] Security alert emails (new device, password change, recovery email change; 2FA changes come with session 8)

### 8. Two-factor authentication

Spec ADM-SEC-4, ADM-AUTH-2. Boards: 2FA parts of `Admin-Compte-Securite` and `Admin-Connexion`.

Decided (2026-11-11): TOTP through Fortify (no email or SMS codes); the password is checked inline in the Security tab, so Fortify's confirm-password page is off (`confirmPassword => false`); the recovery codes are shown once, through Inertia flash data.

- [x] Users migration (`vendor:publish --tag=fortify-migrations`, keep only the 2FA one), enable the Fortify feature, `TwoFactorAuthenticatable` on `User`, hide its columns
- [x] QR enable and confirm, 8 recovery codes, regenerate, disable (password required)
- [x] Challenge page `/admin/deux-facteurs` with its routes in `routes/admin.php` (Fortify's are ignored), recovery code login, `two_factor_used` in the history (`RecordLoginEvent` also records on the challenge route and on `TwoFactorAuthenticationFailed`)
- [x] Security alert on 2FA enable and disable (`TwoFactorEnabled`, `TwoFactorDisabled`, implementing `SecurityAlert`)

## Article editor helpers

### 9. Word import and editor helpers

Spec §5.3.3, ADM-ART-26, ADM-ART-27. Boards: state sections of `Admin-Article-Editeur` and `Admin-Article-Editeur-360`.

Deferred after the account sessions (decided 2026-11-10).

Dependency: `mammoth` (npm, approved 2026-11-13). Gemini is called through Laravel's `Http` client, with no package.

Decided (2026-11-13): the import works from a template, `public/modeles/modele-article.docx`, whose bracket markers split the document: `[Titre]`, `[Chapô]` and `[Corps]` open a section, `[Encadré]` … `[Fin encadré]` wrap an Encadré. Images in the document are not imported (warning only); the author adds them in the editor. The SEO description and the keywords are not in the template: one « Générer avec l’IA » button fills both with Gemini on the free tier (`GEMINI_API_KEY`, model `GEMINI_MODEL`, default `gemini-3.5-flash-lite`), accepting that Google may use the text sent to improve its products. Mammoth converts the file in the browser; `App\Support\WordImport` checks the markers and sanitizes on the server.

- [x] `.docx` modal with the template link, conversion in the browser, marker check on the server, pre-fill, replace confirmation, French errors
- [x] « Générer avec l’IA » for the SEO description and the keywords (Gemini)
- [x] Warnings on save for missing alt text, heading levels and table headers (A11Y-BODY-5)

## Subscribers and newsletter

### 10. Subscribers and public subscription

Spec §4.7, §5.5.1, §7.6. Boards: `Admin-Abonnements`, `Admin-Abonnements-360`, `Composants-Abonnement`, `Confirmations`.

Decided (2026-11-13): Q3 is Brevo through its SMTP relay (`smtp-relay.brevo.com:587`) with Laravel's built-in `smtp` mailer, so no package and a later provider change is `.env` only; webhooks stay in session 12. No disposable blocklist package: a committed snapshot of the CC0 list `disposable-email-domains/disposable-email-domains` (`resources/data/disposable-domains.txt`), refreshed weekly into `storage/app` by a `subscriptions:update-disposable-domains` command (`Http`, keeps the old file when the download looks wrong), matching parent domains too. A valid email is `email:rfc`, a domain with an MX (or A) record checked through a `DnsResolver` class faked in tests, not disposable, then confirmed by the double opt-in click.

- [x] `Subscription` model and additive migration (`confirmed_ip`, `last_confirmation_sent_at`), status enum and scopes, `Prunable` for 30-day pending (PUB-SUB-9), restore soft-deleted rows on resubscribe
- [x] `SubscribeRequest` (format, MX, disposable, honeypot), 5 per hour per IP, same answer for known addresses, no new email for a confirmed one, 10-minute resend for a pending one (PUB-SUB-2…5)
- [x] Double opt-in: queued confirmation email, signed 48 h confirm link, signed unsubscribe link with one-click POST, one `subscription-status` page (confirmed, expired, unsubscribed), branded shared mail template (`vendor:publish --tag=laravel-mail`)
- [x] Wire `resources/js/components/public/subscription-block.tsx` (`useForm`, honeypot, success through the `subscribed` flash)
- [x] Admin list: search, status filter (shared `components/admin/status-filters.tsx`), permanent delete with confirmation; « Newsletters envoyées » tab and « Créer une newsletter » shown disabled until session 11
- [x] Remove ADM-SUB-5 from the spec (CSV export dropped on the canvas)

### 11. Newsletter composer

Spec §5.5.2, §5.5.3. Boards: `Admin-Newsletter`, `Admin-Newsletter-360`, « Newsletters envoyées » section of `Admin-Abonnements`, `Newsletter`, `Newsletter-360`.

Decided (2026-11-13): the « Insérer un article » card is stored as a `<div data-article-card="{id}">` placeholder (kept only by `ArticleHtml::clean(…, allowArticleCards: true)`, non-editable preview in TinyMCE) and `App\Support\Newsletter\NewsletterRenderer` renders the real card from the live article, dropping unpublished ones. « Sélection » opens a modal with a searchable, paginated checkbox list of confirmed subscribers; a draft's selection is stored as pending `newsletter_recipients` rows. `utm_campaign` is `Str::slug(subject)`, with no slug column. The email's CSS is inlined with `tijsverkoyen/css-to-inline-styles`, already installed through `laravel/framework`. The test send goes synchronously to the author, its « Se désabonner » link pointing to the home page. « Envoyer » stays disabled until session 12.

- [x] `newsletters` and `newsletter_recipients` migrations
- [x] Sent list, draft save, reopen, duplicate (sent newsletters open read-only, as the email plus their counts)
- [x] Composer, article picker and card block with UTM links
- [x] Branded template, desktop and mobile preview, test send, recipient selection

### 12. Newsletter sending

Spec ADM-SUB-26…30, §7.6.

Decided (2026-11-13): one queued job per recipient (`SendNewsletterToRecipient`) through the `newsletter` rate limiter, 60 a minute and 250 a day by default (`NEWSLETTER_PER_MINUTE`, `NEWSLETTER_PER_DAY`: Brevo's free plan sends 300 a day, transactional included), so a larger list finishes the next day; a job retries for a week and fails after 3 errors. « Envoyer » freezes the recipients and the email (`newsletters.html`, rendered once with an unsubscribe placeholder that each job replaces). The Brevo webhook (`/webhooks/brevo`, `BREVO_WEBHOOK_TOKEN`) unsubscribes on hard bounce, spam and unsubscribe; a hard bounce also moves its recipient from « remis » to « échec » through `X-Mailin-custom`. The publish toast's link stays 10 s and pauses on hover or focus.

- [x] Send confirmation, queued batches within the provider rate limit
- [x] Per-recipient tracking, 3 retries, statuses, personalised unsubscribe link
- [x] Bounce and complaint webhooks
- [x] « Envoyer par email aux abonnés » shortcut on the publish toast
- [x] « Envoyer un test » also goes to the verified recovery email (ADM-SUB-24, feedback after session 11)

## Analytics

### 13. Analytics dashboard

Spec §5.2, §7.6. Boards: `Admin-Analytique`, `Admin-Analytique-360`.

Dependency: none (decided 2026-11-13): the GA4 Data API is called through Laravel's `Http` client with a service-account JWT signed by `openssl_sign`, no package. A real check needs the service account (added as a Viewer on the GA4 property) and the property ID from the user. The public cookie banner and the GA4 tag do not exist yet, so until session 14 the dashboard has no data to show and displays its « indisponibles » message. Top 10 articles are matched to articles by the slug in `pagePath`, old slugs included. Google takes 3 to 30 seconds to compute a report it has not seen lately (and answers at once to a known one), so the client waits 45 s with one retry, forces IPv4, caches each report on its own for an hour, and `analytics:refresh` (scheduled every 30 minutes) keeps all three periods warm: production needs the scheduler running.

- [x] Blog figures from the database
- [x] GA4 Data API with service account, 1 hour cache, period selector and comparison, unavailable message
- [x] KPI tiles, page views line chart (accessible SVG, hover tooltip, table view; load the `dataviz` skill), top 10, sources, devices, countries
- [x] `/admin` becomes this page; remove the session 1 redirect; add « Analytique » back at the top of `sidebar-nav.tsx`

## Public tracking

### 14. Cookie banner and GA4 tag

Spec PUB-MISC-2, NFR-PRIV-1, `docs/public-design-system.md` §5 (Toast, cookie banner), `docs/seo-accessibility.md`. Labels exist in `labels.cookies`; the privacy policy already mentions the `_ga` cookies. Moved out of session 13 (decided 2026-11-13): nothing loads the tag today.

- [x] Cookie banner (Accepter, Refuser, Personnaliser), consent kept in a 6-month cookie `randy-blog-consent` (as the privacy policy says), same-weight buttons, focus and live region per the accessibility rules, footer « Gérer les cookies » reopens the dialog
- [x] GA4 tag loaded only after consent, from `services.google_analytics.measurement_id` (shared as `analytics.measurementId`, `null` on `/admin`); never loaded on `/admin`
- [x] Privacy policy checked against the tag. No Content-Security-Policy exists, so none was checked: NFR-SEC-2 headers (HSTS, `X-Content-Type-Options`, `Referrer-Policy`, CSP for TinyMCE, GA4 and Cloudinary) are still open, for a later session
- [ ] Verify in the browser that no request to Google leaves before consent, then that data reaches the session 13 dashboard

## Pre-launch fixes

Feedback from 2026-11-15, to fix before the launch.

### 15. Home page: each article once

Spec §4.1 (PUB-HOME-1, -3, -4, -6), `docs/public-design-system.md` §6 (Home). Board: `Accueil`, `Accueil-360` (no visual change). Code: `app/Http/Controllers/HomeController.php`.

Today PUB-HOME-6 lets category rows and « Tous les articles » repeat articles, so the 5 articles of « Dernières publications » show again below (for example `premiere-guerre-mondiale-gloire-et-desillusion-des-tirailleurs-malgaches` in « Histoire » and « Tous les articles »). New rule: an article appears at most once on the home page. Sections claim articles in page order: « Dernières publications », then each category row from the top, then « Tous les articles ». An article in several categories goes to the first row that still has room for it.

Decided (2026-11-15): a category row takes its newest articles not claimed above, going further back in the category as needed; with fewer than 4 left it shows what remains (the rest of the row stays empty on large screens), with none left it is skipped and the next category takes its place. Categories still qualify on ≥ 3 published articles counted before exclusion, and rows keep their order (newest article overall). Every `?page=n` of « Tous les articles » excludes the same articles, so « Voir plus » never repeats a card. « Dernières publications » drops its « Voir plus » anchor when « Tous les articles » is empty.

- [x] Update the spec: PUB-HOME-6 becomes « an article MUST NOT appear twice on the home page », the claim order above, and PUB-HOME-3's rows show what remains after exclusion
- [x] `HomeController`: compute the claimed IDs once per request (latest, then rows in order, with the « room left » rule for multi-category articles), exclude them from « Tous les articles » and its pagination, keep the lazy props and the « Voir plus » partial reload cheap (no refetch of every section)
- [x] Pest tests: no article ID twice across `latest`, `categorySections` and `articles` (page 1 and page 2), a multi-category article in one row only, a short row kept and an empty one skipped for the next category, `?page=2` still renders server-side

### 16. Article audio upload and player

Spec Q1 (to close), §5 article editor (ADM-ART-20…27), `docs/public-design-system.md` §5 (AudioSlot, tools bar), `docs/seo-accessibility.md`. Boards: `Article`, `Article-360` (AudioSlot default and playing states already drawn), `Admin-Article-Editeur` / `-360` (no audio field yet: draw it on the canvas before coding). Code: `resources/js/components/public/audio-slot.tsx`, the Cloudinary upload service from session 4.

Decided (2026-09-30): the author generates the MP3 with Piper on their own computer and uploads it per article; no browser speech, no cloud TTS. Stored on Cloudinary (resource type `video`, which covers audio, like the V1 MP4s), whose upload answer gives the real duration.

Decided (2026-11-15): MP3 and M4A, 50 MB at most (dev `post_max_size` 64 MB, `upload_max_filesize` 55 MB, Octane `max_execution_time` 120 s so the save can forward the file to Cloudinary); a published article's audio can be replaced or removed, the old file deleted as for covers; without audio the share buttons stay on the right on desktop; the file goes with the article form like the cover, not through a separate endpoint, so an abandoned pick leaves no orphan file on Cloudinary. The editor field is drawn on `Admin-Article-Editeur` / `-360`.

- [x] Additive migration: `audio_url` and `audio_duration` (seconds), both nullable, on `articles`; cast and fillable; audio deleted from Cloudinary on replace, on removal and on permanent delete
- [x] Audio upload sent with the article form (authenticated, same signed HTTP as images, `video` resource type, `audio` folder), validation (type, size), French errors, feature tests
- [x] Editor: « Audio de l'article » field (pick, upload progress, file name and duration, listen, replace, remove), saved with the article; publishing does not require it; autosave does not keep the picked file
- [x] Public article: `AudioSlot` rendered only when the article has audio, otherwise the tools bar holds the share buttons alone and nothing announces a missing player; real player (play/pause button with `aria-label` that switches, `1:24 / 6:00`, 4 px progress bar in accent-600 that can be clicked and moved with the keyboard as a slider, `preload="none"`), duration from `audio_duration` instead of the reading time
- [x] Update spec Q1 as decided and the AudioSlot notes in `docs/public-design-system.md` §5 (no longer static)
- [x] Pest tests: article with audio exposes it to the page, article without audio does not; validation of the upload; Cloudinary delete on replace (faked HTTP)

## Launch

### 17. Preview deploy at next.randy-donny.com

Spec INF-2, INF-4, NFR-SEC-2, NFR-SEC-5, §7.8, `docs/Infrastructure.md` §7, the deploy repository below.

Decided (2026-11-13): backups are manual: the user downloads `pg_dump` files from the host to their own computer, so no automated backup is set up (INF-5 dropped). Q5 closed: `/profil/{slug}`, with the 301 from `/profile/{slug}` already in `routes/web.php`. The GA4 measurement ID `G-5ZEWQRGZV5` from V1 is confirmed. The CSP ships as `Content-Security-Policy-Report-Only` at launch, so TinyMCE, GA4 or Cloudinary cannot break on day one, and is enforced in a later session once the reports are clean.

Decided (2026-11-28), replaces the 2026-11-13 Q7 decision « V2 replaces V1 on the same host » in one step: V2 first runs alongside V1 on the same host, at `https://next.randy-donny.com`, with its own database. That database is restored from a V1 backup and then gets every V2 migration. V1 stays the live site at `randy-donny.com` and keeps its own database, untouched. The switch to `randy-donny.com` is session 18, once V2 has been checked on the host.

Open decisions, asked at the start of the session with the recommendation given:

- Database: recommended a separate `db-v2` service on `postgres:18-alpine` with its own volume, rather than a second database inside V1's Postgres 16. It matches development (18), leaves V1's data untouched, and becomes the production database at the cutover, so the move from 16 to 18 happens now rather than on launch day.
- Service names: recommended `blog-v2`, `blog-v2-queue`, `blog-v2-scheduler` and `db-v2`, kept after the cutover, so session 18 only changes Traefik host rules instead of renaming containers and volumes.
- Image tag: V1's Watchtower pulls `maxr522/personal-blog:latest`, so V2 must not push `latest` before the cutover or V1 would be replaced. Recommended: CD pushes `next` and the version tag on a `v*` tag; the V2 services follow `next`; session 18 moves them to `latest`.
- Access to the preview: recommended public but not indexed (below), so phones, Lighthouse and testers reach it without a password; alternative a Traefik basic-auth middleware on the `next` host.
- Cloudinary: V1 and V2 share the account, and V2 deletes the old file when a cover, image or audio is replaced or an article is permanently deleted. On the preview that would delete files V1 still shows. Recommended: on the preview, uploads go to a `next/` folder prefix and Cloudinary deletes are skipped (logged instead), both behind config so production is unchanged.

The preview holds real data (V1 subscribers, real article URLs), so it must not act on the outside world. Preview mode is one config flag (for example `APP_ENV=staging` or `SITE_PREVIEW=true`, chosen in the session), tested with Pest:

- No indexing: `X-Robots-Tag: noindex, nofollow` on every response (extend `NoIndexHeader`), `robots.txt` with `Disallow: /`, IndexNow off (no `INDEXNOW_KEY`), the sitemaps not submitted anywhere.
- No mail to real people: every mail goes to the author's address (`Mail::alwaysTo()`), and the newsletter send never reaches subscribers; the Brevo webhook keeps pointing at V1.
- No analytics pollution: GA4 tag off (no measurement ID); `analytics:refresh` may still read the property, it only reads.

Deployment lives in a separate repository, `/home/mario/Projects/deploy-personal-blog` (private, `MaxR522/deploy-personal-blog`): one Docker Compose file on the host runs Traefik v3.6 (TLS through Let's Encrypt, HTTP → HTTPS, `www` → apex 301), Postgres 16 (`db`), V1 (`blog`, image `maxr522/personal-blog:latest` from Docker Hub, port 8000), Mémoire du monde (`unesco`, built on the host, not touched by these sessions) and Watchtower (pulls every 60 s and restarts labelled containers). V2 is added to that file next to `blog`; V1's services stay as they are until session 18. Found on 2026-11-13:

- Secrets in git: `config.json` (Docker Hub credentials, mounted by Watchtower) is committed, and `.env.example` carries an `APP_KEY`. Remove both from the repository, rotate the Docker Hub token, and keep the real `.env` files and `config.json` only on the host.
- Postgres publishes `5432:5432` on the host: drop the port mapping on `db` (V1 reaches it on the Compose network; dumps go through `docker exec`) and never add one on `db-v2`.
- Laravel sits behind Traefik but trusts no proxy: every request looks like it comes from Traefik's IP, so the per-IP rate limits (subscription 5 an hour, login, 2FA) would hit all visitors at once, and `https` URLs depend on `X-Forwarded-Proto`. Add `trustProxies` for the Compose network in `bootstrap/app.php`, with a test.
- The `blog` service lists every variable one by one, so V2's new ones (`GEMINI_*`, `GOOGLE_ANALYTICS_*`, `BREVO_WEBHOOK_TOKEN`, `NEWSLETTER_*`, `INDEXNOW_KEY`, `INERTIA_SSR_*`, `APP_DISPLAY_TIMEZONE`, `SESSION_SECURE_COOKIE`) would be missing: V2 services use `env_file` with their own `.env.v2`, separate from V1's `.env`.
- V1 paths do not fit V2: the healthcheck calls `/health` (V2: `/up`), volumes mount `/var/www/html/storage` (V2 image: `/app`), and the anonymous `/var/www/html/public` volume can keep serving old Vite assets after an image update: V2 services drop it, the assets ship in the image.
- No queue worker and no scheduler run in production, and V2 needs both (mails, newsletter, analytics, pruning, IndexNow). Recommended: `blog-v2-queue` (`queue:work`) and `blog-v2-scheduler` (`schedule:work`) services from the same image instead of a process manager inside one container, so each restarts and logs on its own (asked at the start of the session, since spec INF-2 says process manager: update INF-2 if chosen); the SSR server (`inertia:start-ssr`) runs beside Octane in the `blog-v2` container.
- Watchtower redeploys any new image within a minute, with `migrate --force` at start: push only from the CD workflow on a `v*` tag (plus the version tag, for rollback). `deploy.replicas` and `update_config` are Swarm-only and ignored by Compose: remove them.
- Loose ends: `conf/fail2ban.yml` is not wired into Traefik (no plugin loaded), the Traefik rate limit is commented out, `/var/log/traefik` has no rotation, and the `www` redirect regex leaves its dots unescaped. Fix what is quick; the rest goes to `to-do-security.md`.

- [ ] V1 dump rehearsed locally first, before anything is deployed (§7.8): restore a fresh `pg_dump` of the V1 production database (`docs/dump-database.md` in the deploy repository) into a local scratch database, mark the V1 migrations as run, run the V2 additive migrations, clean up duplicate `article_categories`, recompute `read_duration`, check every article has a slug, then check the site and the admin on that data (articles, categories, author profile, subscribers, search, images); fix any migration that fails on real data. Write the steps as one script (or artisan command) so the host and session 18 replay them unchanged
- [ ] Production image (INF-2): multi-stage `Dockerfile` target, `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build && npm run build:ssr`, no Node dev server, `docker/php/prod.ini` (OPcache on with `validate_timestamps=0`, errors logged not displayed, `post_max_size=64M` and `upload_max_filesize=55M` like `dev.ini` for the 50 MB article audio), non-root user, plain HTTP on 8000 (Traefik ends TLS); the same image serves `blog-v2`, `blog-v2-queue` and `blog-v2-scheduler`
- [ ] Start script of `blog-v2`: `migrate --force`, `optimize` (config, routes, views, events), then Octane (FrankenPHP) and `inertia:start-ssr`; `queue:restart` on deploy; healthcheck on `/up`
- [ ] `trustProxies` for Traefik, with a test that the client IP and `https` come from the forwarded headers
- [ ] Security headers (NFR-SEC-2, left open by session 14), set in a Laravel middleware so they are tested: HSTS, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, CSP in report-only mode allowing TinyMCE (self-hosted), GA4 and Cloudinary, with Pest tests on the headers
- [ ] Preview mode as decided above (noindex everywhere, `robots.txt` disallow, mail redirected to the author, newsletter blocked, GA4 and IndexNow off, Cloudinary `next/` prefix and no deletes), with Pest tests for each guard on and off
- [ ] CD (INF-4): GitHub Actions workflow that builds the production image and pushes it to Docker Hub (`maxr522/personal-blog`) as `next` and the version, on a `v*` tag, after the `tests` job passes; never `latest` before session 18
- [ ] Deploy repository: `blog-v2`, `blog-v2-queue`, `blog-v2-scheduler` (image tag `next`, `env_file: .env.v2`, Watchtower label) and `db-v2` (Postgres 18, own volume, no published port); Traefik router for ``Host(`next.randy-donny.com`)`` with Let's Encrypt; V1's `blog`, `db` and `unesco` unchanged apart from the fixes above; secrets out of git; `.env.v2.example` for V2 with placeholder values only (`APP_ENV`, `APP_URL=https://next.randy-donny.com`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `LOG_LEVEL=warning`, `DB_HOST=db-v2`, Brevo SMTP, `CLOUDINARY_URL`, `GEMINI_API_KEY`, GA4 service account, `BREVO_WEBHOOK_TOKEN`, the preview flag) (NFR-SEC-5); README with the deploy and rollback steps
- [ ] DNS: `next.randy-donny.com` A (and AAAA if the apex has one) record to the host; certificate issued
- [ ] V2 database on the host: fresh V1 dump taken with `docker exec` on `db`, restored into `db-v2`, then the rehearsed script replayed (V1 migrations marked as run, V2 migrations, cleanups); V1's database is only read
- [ ] Manual backup procedure in `docs/dump-database.md` of the deploy repository: the `pg_dump` commands for V1 (`db`) and V2 (`db-v2`), the `scp` download to this computer, and the restore; drop the `personal-blog-2` lines
- [ ] Preview checks on `next.randy-donny.com`: row counts match V1, every published article URL answers 200, images load, the author logs in with 2FA, a test subscription mail reaches the author only, the queue worker and the scheduler run (`schedule:list`), `X-Robots-Tag: noindex` on every page, no GA4 request, Lighthouse on home and an article, `randy-donny.com` (V1) and Mémoire du monde still answer unchanged
- [ ] Update spec Q7 and §7.8 with the two-step launch, and `docs/Infrastructure.md` with a preview section (services, image tags, `.env.v2`, deploy, manual backups)

### 18. Cutover: V2 replaces V1 at randy-donny.com

Spec §7.8, `docs/Infrastructure.md` §7, the deploy repository. Starts once session 17's preview checks pass and the author approves the preview.

Open decision, asked at the start: what happens to data written on the preview. Recommended: the preview database is thrown away and `db-v2` is restored again from the final V1 dump, because V1 keeps receiving subscribers and edits until the cutover; anything typed on the preview that must stay is redone in V1 before the freeze, or after the launch in V2. Alternative: freeze V1's admin for the whole preview and keep `db-v2` as it is, adding only the subscribers V1 received since.

- [ ] Freeze: V1 in maintenance mode; final V1 dump downloaded and kept for rollback, with the V1 compose file, its `.env` and the V1 image tag (pinned, not `latest`)
- [ ] `db-v2` restored from that final dump, the rehearsed script replayed, row counts checked against V1
- [ ] Production config: preview flag off, `APP_URL=https://randy-donny.com`, GA4 measurement ID `G-5ZEWQRGZV5`, `INDEXNOW_KEY`, real mail, Cloudinary prefix and deletes back to normal; config cached again
- [ ] CD pushes `latest` (and the version) from now on; the V2 services move from `next` to `latest`; V1's `blog` service removed from Watchtower's labels first so it can never pull a V2 `latest`
- [ ] Traefik: `randy-donny.com` and `www` (301 to apex) routed to `blog-v2`; `next.randy-donny.com` answers a 301 to the same path on `randy-donny.com`; V1's `blog` and `db` stopped, their volume kept until the rollback window is over; `unesco` stays up throughout
- [ ] External services: Brevo sender domain with SPF, DKIM and DMARC; Brevo webhook to `https://randy-donny.com/webhooks/brevo` with the token; GA4 service account added as Viewer on the property; Google Search Console with `sitemap.xml` and `sitemap-news.xml`; Cloudinary upload preset and folders checked; files uploaded under `next/` during the preview kept or cleaned up
- [ ] Launch checks (§7.8 step 6): row counts match V1, every published article URL answers 200, images load, the author logs in with 2FA, the confirmed-subscriber count matches, a test subscription email arrives through Brevo, the queue worker and the scheduler run (`schedule:list`, `analytics:refresh`), `robots.txt` indexable and `X-Robots-Tag` absent, Mémoire du monde still answers, then close session 14's last box in production
- [ ] Rollback written and rehearsed on paper: Traefik back to V1's `blog`, V1 started on its kept volume with the pinned image
- [ ] `docs/Infrastructure.md`: production section (deploy repository, services, deploy, rollback, manual backups and restore), remove the preview notes and the « Production: to do » notes; after the rollback window, drop V1's `db` service and volume (asked first)

## Nice to have

Not needed for launch. Take it after session 18.

### 19. Passkeys (nice to have)

Not in the spec yet: add an ADM-SEC requirement first. Boards: draw a « Clés d'accès » row on `Admin-Compte-Securite` / `-360` and a passkey button on `Admin-Connexion` / `-360` before coding.

Decided (2026-11-11): Fortify's passkeys (`laravel/passkeys`, already installed with Fortify); dependency `@laravel/passkeys` (npm, 0.4.1, pre-1.0) approved. A passkey login skips the TOTP challenge: the passkey is itself a second factor. Passkeys are kept in the password manager.

Notes from the 2026-11-13 exploration: Fortify's passkey routes are skipped by `Fortify::ignoreRoutes()`, so redefine them with the `Laravel\Passkeys\Http\Controllers\*` controllers; enable the feature with `Features::passkeys(['confirmPassword' => false])`, since the app has no `password.confirm` route; the app's `fortify.limiters` has no `passkeys` key, so define an admin limiter; passkey login calls `$guard->login()` directly (no Fortify pipeline), so `RecordLoginEvent`'s `routeIs` filter must include the passkey login route, and soft-deleted users need `Passkeys::authorizeLoginUsing`; `@laravel/passkeys` takes per-call `routes` overrides for the French URLs and sends the XSRF token itself.

- [ ] Passkeys migration (`vendor:publish --tag=fortify-migrations`, keep only the passkeys one), enable `Features::passkeys()`, `PasskeyAuthenticatable` and `PasskeyUser` on `User`, routes in `routes/admin.php` with throttles, management guarded by the password inline as in session 8
- [ ] Security tab « Clés d'accès » row: add (name), list (name, added, last used), delete (password required)
- [ ] Login page: « Se connecter avec une clé d'accès » button and conditional UI (autofill from the email field)
- [ ] `RecordLoginEvent` records passkey logins (history shows « Clé d'accès »), security alert on passkey added and deleted
