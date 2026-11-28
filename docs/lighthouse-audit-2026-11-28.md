# Lighthouse audit (2026-11-28)

Lighthouse audit of the V2 public pages on a local production-like build of `main` (`ced0922`), with the findings and a fix plan. Production (randy-donny.com) still runs V1, so these numbers describe what V2 will ship, not the live site.

## 1. Method

- Lighthouse 12.8.2 CLI (`npx lighthouse@12.8.2`), headless Chromium 156 (Playwright build). The Claude in Chrome extension cannot trigger the DevTools Lighthouse panel, so the CLI ran against the same Chromium engine.
- Mobile: default preset (Moto G Power emulation, simulated slow 4G: 150 ms RTT, 1.6 Mbps, CPU ×4). Desktop: `--preset=desktop`.
- Production assets: `npm run build:ssr`, `public/hot` moved aside, `php artisan inertia:start-ssr` in the app container. HTML was checked to be server-rendered (`<main id="contenu">` present in the response). A first run without the SSR server gave the same scores within 5 points. Do not audit with `public/hot` present: the page then loads unbundled, unminified modules from the Vite dev server (86 requests and 11.5 MB on the home page, performance 57, LCP over 60 s), which says nothing about production.
- Local responses carry `X-Robots-Tag: noindex, nofollow` (`NoIndexHeader`, SEO-CRAWL-2), which fails `is-crawlable` and caps SEO at 63 to 69. SEO was run a second time with `SEO_INDEXABLE=true`, as `config/blog.php` documents. `.env` and `public/hot` were restored afterwards.
- Pages: home, one article (`/articles/premiere-guerre-mondiale-gloire-et-desillusion-des-tirailleurs-malgaches`), search (`/recherche?q=guerre`), author profile (`/profil/randy-donny`). The 404 page cannot be audited: Lighthouse aborts on a 404 document (`ERRORED_DOCUMENT_REQUEST`).
- Raw HTML and JSON reports: `/tmp/claude-1000/-home-mario-Projects-randy-blog/66760b75-5ff7-4828-ae52-8e36d5115c43/scratchpad/lh2/` (performance, accessibility, best practices) and `/tmp/claude-1000/-home-mario-Projects-randy-blog/66760b75-5ff7-4828-ae52-8e36d5115c43/scratchpad/lh3/` (SEO, indexable). The scratchpad is temporary: rerun section 5 to regenerate them.

## 2. Scores

| Page | Device | Performance | Accessibility | Best practices | SEO (indexable) |
| --- | --- | --- | --- | --- | --- |
| Home | Mobile | 81 | 100 | 100 | 100 |
| Home | Desktop | 99 | 100 | 100 | 100 |
| Article | Mobile | 84 | 100 | 100 | 100 |
| Article | Desktop | 99 | 100 | 100 | 100 |
| Search | Mobile | 86 | 100 | 100 | 63 (expected) |
| Profile | Mobile | 87 | 100 | 96 | 100 |

Search keeps `noindex, follow` on purpose (`Seo::search`, `SeoData::NoIndexFollow`), so its SEO score is expected and is not a finding.

### Core metrics (mobile, simulated)

| Page | FCP | LCP | TBT | CLS | LCP element |
| --- | --- | --- | --- | --- | --- |
| Home | 2.6 s | 4.3 s | 90 ms | 0 | Featured card image (Cloudinary, 140 KB JPEG) |
| Article | 2.6 s | 3.9 s | 20 ms | 0 | Header standfirst `<p>` |
| Search | 2.5 s | 3.8 s | 30 ms | 0 | Result excerpt `<p>` |
| Profile | 2.3 s | 3.6 s | 20 ms | 0 | Biography `<p>` |

Observed (unthrottled) FCP is 150 to 360 ms and observed LCP at most 475 ms, so the mobile scores come from what sits on the critical path under slow 4G, not from slow rendering. CLS is 0 everywhere and TBT stays low. Desktop LCP is 0.9 to 1.0 s.

## 3. Findings

Ordered by impact on the mobile performance score.

### F1. Every Inter weight is downloaded twice, and the woff2 preloads are wasted (high)

The `fonts` option of `laravel-vite-plugin` 3.2.1 (`bunny('Inter', …)` in `vite.config.ts`) generates `public/build/assets/fonts-*.css` with one `@font-face` per format: a rule with the `.woff2` file, then a second rule with identical descriptors (family, style, weight, unicode-range) and the `.woff` file. When two rules match, the browser uses the last one, so it fetches the `.woff` files. Bunny's own CSS lists both formats in a single `src` (`url(…woff2) format('woff2'), url(…woff) format('woff')`), which is the correct form.

Effect on every page, from the article waterfall: the four preloaded `.woff2` files (400, 500, 600, 700, about 24 KB each) download first and are never used, then four `.woff` files (about 31 KB each, `VeryHigh` priority, including 400 italic) download again. About 220 KB of fonts sit on the critical path instead of about 75 KB. This is the main contributor to the 2.3 to 2.6 s simulated FCP and to the text LCP of the article, search and profile pages (render delay 3.1 to 3.5 s, load delay 0).

### F2. Static assets have no cache lifetime (high)

`/build/assets/*` (JS, CSS, fonts) is served without `Cache-Control` locally (Octane on FrankenPHP) and on production today (`curl -I https://randy-donny.com/build/assets/app-2kE9su3T.js`: `etag` and `last-modified` only). Lighthouse flags 21 to 25 resources and about 390 KB per page (`uses-long-cache-ttl`, `cache-insight`). Repeat visits revalidate every file. The file names are content-hashed by Vite, so they can be cached for a year as `immutable`. Compression is already on (zstd), so nothing to do there.

### F3. Home LCP image: late connection and oversized bytes (medium)

The home LCP is the featured card image. It already has `loading="eager"` and `fetchpriority="high"` and is in the server-rendered HTML. Remaining cost (mobile): 578 ms load delay and 3.15 s load time.

- No preconnect to `https://res.cloudinary.com`: Lighthouse estimates 150 ms saved on mobile and 90 ms on desktop (`uses-rel-preconnect`).
- The featured card has `sizes="(min-width: 1280px) 596px, (min-width: 1024px) 48vw, 100vw"` (`resources/js/components/public/article-cards.tsx:66`). On mobile the image is 380 px wide inside the 16 px gutters, not 100vw, and with `[240, 360, 480, 640, 960, 1280]` the browser picks the 960 px file (140 KB).
- `f_auto` returns JPEG for this image even to a browser that accepts AVIF (`f_avif` gives 122 KB for the same 960 px), so the format saving is small. Width and quality are the levers. `image-delivery-insight` reports 341 KB of possible savings across the home page images, mostly 480 px files shown at 248 px.

### F4. Author avatar returns 404 (medium, best practices)

`/profil/randy-donny` logs `Failed to load resource: 404` for `https://res.cloudinary.com/randy-blog/image/upload/w_480,c_limit/v1728624075/xbahy3iiwxyy31f6prio.jpg`. The stored `users.avatar` points at a Cloudinary asset that no longer exists (the untransformed URL is also 404). This is the only best-practices failure (96) and the profile shows no portrait. It is data, not code, but the same URL may be carried over to V2 production.

### F5. Unused JavaScript in the main chunk (low)

`app-*.js` is 120 KB compressed (368 KB raw) and about 58 % of it is unused on first load (66 to 72 KB, `unused-javascript`). It holds React, React DOM and the Inertia client, which every page needs to hydrate, so the realistic gain is small. The page also loads about 20 module chunks, several under 1 KB (one per Lucide icon: `arrow-left`, `arrow-right`, `x`, `check`, `eye`, `play`), which cost requests on slow connections.

### F6. Forced reflow during hydration (low)

`forced-reflow-insight` reports 46 ms of unattributed reflow on the article page and a reflow in `page-announcer` on the home page. Small, but worth a look while touching the layout.

### Not findings

- Accessibility is 100 on every audited page.
- SEO is 100 on home, article and profile once indexing is allowed. Local `noindex` is by design (SEO-CRAWL-2).
- CLS is 0 and TBT under 100 ms on mobile.

## 4. Fix plan

Each step is one small change, verified by rerunning section 5 on the pages listed. Expected gains are estimates from the Lighthouse opportunities, not measurements.

### Step 1. Serve each Inter weight once, as woff2 (F1)

- [x] Check whether a `laravel-vite-plugin` release after 3.2.1 merges the formats into one `src`. None: 3.2.1 is the latest. The cause is `generateFontFace` in the plugin, which writes one rule per unicode-ranged file and joins into one `src` only the files without a range.
- [x] Without a new dependency: the latin woff2 files of Inter 400 to 700, upright and italic, are in `resources/fonts/` (byte-identical to the files `bunny()` fetched, with the SIL OFL licence in `resources/fonts/OFL.txt`), and `vite.config.ts` uses `local('Inter', { variants })`. Variants are listed explicitly: the `src` glob shorthand inferred 400 for every upright file. Local files carry no `unicode-range`, so each weight and style gets one rule with one woff2 `src`.
- [x] Preload the weights every audited page fetches on first load: 400, 500 and 600 upright. 700 was preloaded but never used. 400 italic is fetched but not preloaded.
- [x] Verify: only four woff2 files load on every audited page (400, 500, 600, 400 italic), no `.woff` request, each preloaded file is used.
- Result (mobile, same setup as section 1): home 81 → 87 (FCP 2.6 → 1.9 s, LCP 4.3 → 3.7 s), article 84 → 92 (LCP 3.9 → 3.2 s), search 86 → 93 (LCP 3.8 → 3.0 s), profile 87 → 96 (LCP 3.6 → 2.7 s).

### Step 2. Cache hashed assets for a year (F2)

- [x] Send `Cache-Control: public, max-age=31536000, immutable` for `/build/assets/*`. No forked Caddyfile and no Traefik middleware: Octane's FrankenPHP command merges `config('octane.caddy.env')` into the Caddy environment, and its stock Caddyfile injects `CADDY_SERVER_EXTRA_DIRECTIVES` inside the `route` block before `php_server` (Octane only fills it for Mercure, which the app does not use). `config/octane.php` sets it to `header` directives behind named matchers with `file`, so the rule ships with the app, applies in development and in the future production image, and stays off Laravel's 404 for a missing file.
- [x] HTML stays uncacheable (`no-cache, private`), and `favicon.ico`, the PNG favicons, `apple-touch-icon.png`, the `android-chrome-*` icons and `site.webmanifest` get one day (`public, max-age=86400`), since their names are not hashed.
- [x] Verify: `curl -sI` locally (production build, `public/hot` moved aside) shows `immutable` on JS, CSS and woff2 with zstd kept, one day on the icons, `no-cache, private` on `/` and on `/build/assets/missing.js` (404). Lighthouse `uses-long-cache-ttl` passes on home (0 resources found). Recheck with `curl -sI` after the V2 deploy.
- Result: no score change on a cold load (home mobile 84, within run-to-run noise of step 1's 87), about 390 KB and 20 revalidation requests saved per repeat visit. The Caddy environment is read at `octane:start`: restart Octane, not `octane:reload`, after changing it.

### Step 3. Faster home LCP image (F3)

- [x] Add `<link rel="preconnect" href="https://res.cloudinary.com">` in `resources/views/app.blade.php`, before `@fonts` (no `crossorigin`: images are fetched without CORS). Covered by a test in `tests/Feature/HomePageTest.php`.
- [x] Exact card `sizes` on the home page, from the layout: (100vw − 2 × gutter − grid gaps) / columns, with the gutter at 1 / 1.5 / 2rem from 0 / 768 / 1024 px and the 1.5rem grid gap. `sizes` cannot read CSS variables, so the rule is documented on `ArticleImage`. The lead card is `calc(100vw - 2rem)` on phones (was `100vw`); the tablet and laptop `48vw`, `31vw` and `23vw` of the other home cards became the matching `calc()`. The 96 px compact rows and 248 px category rows were already right. Search and profile cards still use approximate `vw` values (profile rows are `100vw` on phones): same fix if those pages need it.
- [x] Add a 720 width to the card `WIDTHS` in `resources/js/components/public/article-image.tsx`. At 412 px and DPR 1.75 the lead card is 380 × 1.75 = 665 px, so it now gets the 720 file instead of 960.
- [x] `q_auto:eco` for card images only (`CARD_DELIVERY` in `resources/js/lib/cloudinary.ts`; covers and full images keep `q_auto`). On four covers at 720 px: the JPEG lead cover 83 → 66 KB, one WebP 16 → 14 KB, two WebP unchanged, no visible difference at 2× zoom.
- [x] Verify: `uses-rel-preconnect` and `uses-responsive-images` pass on home (mobile and desktop), LCP image 720 px, 65 KB (was 960 px, 140 KB).
- Result (mobile, same setup as section 1, two runs): home 87 → 90 and 91 (FCP 1.8 to 1.9 s, LCP 3.7 → 3.4 to 3.5 s). Desktop 100 (LCP 0.8 s, 640 px image, 59 KB). `image-delivery-insight` still lists about 196 KB, but it compares against CSS pixels and ignores DPR (a 248 px row card at 1.75 needs 434 px, so 480 is right), plus the lead cover that `f_auto` keeps as JPEG (see F3).

### Step 4. Restore the author avatar (F4)

- [x] Re-upload the portrait from the admin profile form (which stores it on Cloudinary with `IncomingTransformation`), or point `users.avatar` at an existing asset. Done by the author from the admin profile form.
- [ ] Before the V2 data migration, check that production avatars and covers resolve (a HEAD request on each distinct Cloudinary URL).
- [ ] Optional: hide the portrait block when the image fails to load, so a broken asset never shows an empty frame.
- Result: profile best practices 96 → 100, no console error.

### Step 5. Trim the JavaScript (F5, F6, optional)

- [x] Group the small icon chunks into one chunk: `build.rolldownOptions.output.codeSplitting.groups` in `vite.config.ts` puts every `lucide-react` module (icons and the shared `createLucideIcon` runtime) in one `icons-*.js` chunk. It holds the admin icons too (20 KB raw, 7.6 KB gzip): the Rolldown bundled with vite-plus 1.5.0 passes no context (`getModuleInfo`) to a group `test`, so a public-only group by importer is not possible. Static first-load JS (manifest closure from `app.tsx` plus the page) goes from 15 to 12 files and +2.4 KB gzip on home, 16 to 11 files and +1.6 KB on article, 15 to 13 files and +2.6 KB on search. Total build 70 → 58 JS files.
- [x] Look at the reflow in `page-announcer.tsx` and in the layout hydration. The `page-announcer-*.js` chunk also contains `useIsScrolled` (`resources/js/hooks/use-is-scrolled.ts`), which reads `window.scrollY` on mount; `PageAnnouncer` itself reads no layout on the first load. `forced-reflow-insight` now passes on every audited page with the hook unchanged, so the reflow most likely came from the late font swap fixed in step 1. Deferring the `scrollY` read was tried and made no measurable difference, so it was not kept.
- [ ] Only if the score still needs it: inspect the `app` chunk with a bundle visualiser (dependency change, needs approval). Not needed: `unused-javascript` is still 65 to 70 KB, which is React, React DOM and the Inertia client.
- Result (mobile, same setup as section 1; A/B against the same build without the icon group): script requests 15 → 12 on home, 16 → 11 on article, 15 → 13 on search, 12 → 11 on profile. Home 90 → 92 (LCP 3.4 → 3.2 s), article, search and profile unchanged at 93, 93 and 96, desktop home 100 both ways. The score difference is within run-to-run noise; the fewer requests are the durable gain.

### Re-audit after steps 1 to 5 (2026-11-28)

Same method as section 1, on `perf/lighthouse-fixes` with the icon group. SEO with `SEO_INDEXABLE=true`.

| Page | Device | Performance | Accessibility | Best practices | SEO (indexable) | FCP | LCP | TBT | CLS |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Home | Mobile | 81 → 92 | 100 | 100 | 100 | 1.9 s | 3.2 s | 60 ms | 0 |
| Home | Desktop | 99 → 100 | 100 | 100 | 100 | 0.4 s | 0.7 s | 0 ms | 0 |
| Article | Mobile | 84 → 93 | 100 | 100 | 100 | 1.9 s | 3.0 s | 20 ms | 0 |
| Search | Mobile | 86 → 93 | 100 | 100 | 63 (expected) | 1.8 s | 3.0 s | 30 ms | 0 |
| Profile | Mobile | 87 → 96 | 100 | 96 → 100 | 100 | 1.7 s | 2.7 s | 20 ms | 0 |

`forced-reflow-insight`, `uses-long-cache-ttl`, `uses-rel-preconnect` and `uses-responsive-images` pass on every page. The Vite dev container rewrites `public/hot` whenever it restarts (including on a `vite.config.ts` change), so stop it (`docker stop randy-blog-vite`) for the length of the audit and start it again afterwards.

### Tests

These are build, header and asset changes with no PHP behaviour change, so no Pest test is required by the project rules, except where one is cheap and durable:

- Step 3: a feature test that the public layout HTML contains the Cloudinary preconnect.
- Step 2: once the production Caddyfile exists, a check in the deploy smoke test (or the E2E roadmap, `docs/e2e-roadmap.md`) that `/build/assets/*` answers with `immutable`.

## 5. Rerun the audit

```bash
npm run build:ssr
mv public/hot /tmp/hot
docker exec -d randy-blog-app php artisan inertia:start-ssr
export CHROME_PATH=~/.cache/ms-playwright/chromium-1248/chrome-linux64/chrome
npx lighthouse@12.8.2 http://localhost:8000/ --chrome-flags="--headless=new --no-sandbox" --output=html --output-path=./lighthouse-home.html
npx lighthouse@12.8.2 http://localhost:8000/ --preset=desktop --chrome-flags="--headless=new --no-sandbox" --output=html --output-path=./lighthouse-home-desktop.html
mv /tmp/hot public/hot
```

For SEO, add `SEO_INDEXABLE=true` to `.env` (on its own line), run `php artisan octane:reload` in the container, audit with `--only-categories=seo`, then remove the line and reload again. Never set it on a public staging copy.
