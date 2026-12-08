# Analytics — month by month

`/admin/analytics` reports the public site a month at a time, in the shape of an AWStats report: summary, monthly history, days of the month, weekdays, hours, pages, where visitors come from, devices / browsers / systems, countries, visit length — plus **Google Search** (what people searched, the pages Google showed, countries, devices, Discover). Founder-only (cockpit).

It reads two sources:

| Source | What it gives | How it arrives |
|---|---|---|
| **Our visit counter** — `page_views` | Views, visitors, visits, pages, sources, device / browser / system, country | The public site's beacon ([`pageview.client.ts`](../../frontend/app/plugins/pageview.client.ts)) on every public route → `POST /v1/track/page-view` |
| **Google Search Console** — `search_console_stats` | Clicks, impressions, CTR, average position, per search / page / country / device; Web and Discover | Nightly `search-console:sync` at 06:00, re-pulling the last 5 days |

## The visit counter

`TrackingController::pageView` stores one row per public page view: path, `ip_hash` (SHA-256 of the IP + app key; the address itself is never kept), user agent, referrer (`document.referrer`), and, since 2026-12:

- **`device` / `browser` / `os`**, read from the user agent by [`UserAgentParser`](../../backend/app/Support/Analytics/UserAgentParser.php). It knows the browsers people actually use, plus the Facebook and Instagram in-app browsers; anything else is "Other". Rows from before then were filled in once by the migration.
- **`country`**, from Cloudflare's `CF-IPCountry` header (two letters; unknown `XX` and Tor `T1` are dropped). This needs Cloudflare's IP Geolocation setting, which is on by default. Rows from before then have none, so the Countries card says "counted since …".

Admin and portal routes are never counted. Obvious robots are dropped on write. Robots that run JavaScript with a normal browser name still count, as with any script-based counter.

### Visits — the AWStats rule

[`MonthlyReport`](../../backend/app/Services/Analytics/MonthlyReport.php) walks a month's views per visitor in time order. **30 minutes with no page view ends a visit.** From visits come:

- **visits** and **pages per visit**;
- **visit length** (first to last view). A one-page visit is 0 s, because there is no second page to time it by. Buckets run 0–30 s, 30 s–2 min, 2–5 min, 5–15 min, 15–30 min, 30 min +;
- **entry / exit pages**;
- **where visitors come from, counted once per visit.** The beacon repeats the landing referrer on every page of a visit, because `document.referrer` doesn't change on in-app navigation, so the old per-view referrer list counted a 5-page Google visit five times. Groups: Direct (no referrer, or our own site) · Search engines · AI assistants · Social media · Other websites. Hosts match whole domains (`reddit.com` is never `t.co`). AI is checked before search (`gemini.google.com` is not Google search). An `android-app://` referrer only matches app ids (the Google app is search, Gmail is not);
- device / browser / system / country, taken from a visit's first view.

**"Visitors" are distinct hashed addresses.** People sharing an office or phone network can count as one, and one person on a phone and a laptop counts as two. Every counter has some version of this.

The counter part of a month is cached: 10 minutes for the current month, 7 days for a finished one (`analytics:month:{Y-m}:v1`; bump the suffix if its shape changes).

## Google Search Console

**Why it's needed.** Search engines stopped passing search words to websites years ago, so a log-based "search keyphrases" list now reads "not provided". Search Console is the only source of what people searched.

**How it's read.** [`SearchConsoleClient`](../../backend/app/Services/Analytics/SearchConsoleClient.php) signs in as a **service account** with no Google SDK: a JWT signed with the account's private key (RS256, `openssl_sign`) is traded at `oauth2.googleapis.com/token` for a token (cached 50 minutes). It then reads `searchconsole.googleapis.com/webmasters/v3/sites/{property}/searchAnalytics/query` with `dataState: all`, paging 25,000 rows at a time. Scope: `webmasters.readonly`.

**What's copied.** [`SearchConsoleSync`](../../backend/app/Services/Analytics/SearchConsoleSync.php) copies, per day, for **web**: `total`, `query`, `page`, `country`, `device`; for **discover**: `total`, `page`, `country`, `device` (Discover has no searches). For a span it **replaces** those days, so the nightly re-pull settles the last 5 days, which Google keeps revising, without duplicates. Rows that land on one key are merged (a query or URL longer than the 1,000 characters kept could otherwise collide).

**`search_console_stats`** — `date`, `search_type` (web / discover), `dimension` (total / query / page / country / device), `key` (the query, page URL, ISO-3166 **alpha-3** country such as `mys`, or `MOBILE` / `DESKTOP` / `TABLET`; null for total), `key_hash` (sha1, for the unique index), `clicks`, `impressions`, `position_sum` (Google's average position × impressions, so any span averages correctly: `SUM(position_sum) / SUM(impressions)`), `synced_at`. Google keeps 16 months; this keeps everything it has copied.

**Delay.** Google's numbers run 2–3 days behind. The page shows "data to {latest date} · last copied {time}". A failed run is kept (`search_console:last_error` in the cache) and shown in red on the Google card until a run succeeds.

**Clicks ≠ our search visits.** Google counts the click on its results page. Our counter misses someone who leaves before the page loads, or who blocks scripts. Trust Google's figures for search, and ours for what people do on the site.

### Connecting it — the owner's steps

1. **Google Cloud** (console.cloud.google.com): create a project (e.g. "Axel Nova Analytics"). Open **APIs & Services › Library**, enable **Google Search Console API**.
2. **IAM & Admin › Service accounts › Create**, name it e.g. `search-console-reader`, no roles needed. Open it, **Keys › Add key › JSON**, and download the file. Note its email (`…@….iam.gserviceaccount.com`).
3. **Search Console** › the `axelnovaventures.com` property › **Settings › Users and permissions › Add user**: the service account's email, permission **Restricted** (read-only).
4. **On the VPS**, in `backend/.env.production`:
   ```
   GOOGLE_SEARCH_CONSOLE_PROPERTY=sc-domain:axelnovaventures.com
   GOOGLE_SEARCH_CONSOLE_CREDENTIALS=<base64 of the JSON key: base64 -w0 key.json>
   ```
   Use `sc-domain:…` for a domain property (DNS-verified, as SEO-AND-DISCOVERY recommends), or the exact `https://axelnovaventures.com/` for a URL-prefix property. The credentials may also be the raw JSON or a path to the file inside the container. Recreate the backend and scheduler containers to pick it up.
5. **Import the history once**, a date about 16 months back (earlier dates are clamped):
   ```
   docker compose -f docker-compose.prod.ghcr.yml exec backend php artisan search-console:sync --from=2025-08-01
   ```
   From then on the scheduler copies every night at 06:00. Without the env vars, the command prints "not connected yet" and exits cleanly, and the Google card shows these steps.

The VPS reaches Google's own hosts (`oauth2.googleapis.com`, `searchconsole.googleapis.com`) directly. They are not behind Cloudflare, unlike `api.resend.com` (see [DEPLOY.md](./DEPLOY.md)). If a run fails with a timeout, check that first.

## API

All `Sanctum (cockpit)`:

| Route | Returns |
|---|---|
| `GET /v1/admin/analytics/report?month=Y-m` | One month: `summary`, `previous` (summary of the month before), `search` (+ `previous`), `days`, `weekdays` (average views), `hours` (app time, Asia/Kuala_Lumpur), `pages` (views / entries / exits, top 25), `sources.groups` + `sources.sites`, `devices`, `browsers`, `systems`, `countries` (`since`, `rows`, `unknown`), `durations`, `liked_projects`, `months` (every month with data, newest first), `search_status`. Default month: the current one; a future month is a 422 |
| `GET /v1/admin/analytics/history?months=12` | The last 3–24 months, oldest first: views, visitors, visits, clicks, impressions |
| `GET /v1/admin/analytics/search?month=&type=web\|discover&dimension=query\|page\|country\|device&page=` | One breakdown, 25 a page, by clicks then impressions: `key`, `label` (country names via PHP intl), `clicks`, `impressions`, `ctr`, weighted `position`; plus `status` (`configured`, `last_synced_at`, `latest_date`, `last_error`). Discover takes no `query` |

`GET /v1/admin/analytics/overview?range=` (the dashboard's Traffic card, and the team portal) and `/analytics/attribution` are unchanged.

## Frontend

[`pages/admin/analytics/index.vue`](../../frontend/app/pages/admin/analytics/index.vue): the month switcher (‹ `AdminSelect` ›, newest first, `?month=` in the URL), then the cards: summary (arrows compare with the month before; for position, down is good), monthly history (click a month to open it), days of the month, weekdays + hours, **Google Search** (`AdminAnalyticsSearchPanel`), pages, sources, devices / browsers / systems, countries, visit length, most-liked projects. Components: [ADMIN-COMPONENTS.md § Analytics](../frontend/ADMIN-COMPONENTS.md#analytics--componentsadminanalytics). Charts follow [UI-STANDARDS § Chart series](../frontend/UI-STANDARDS.md#chart-series): one series in `--chart-primary`, values on hover / tap, every figure also in a list or table.

## Not covered

Hits, bandwidth, file types, robot visits and HTTP status codes exist only in server logs. The counter runs in the visitor's browser and never sees them.

## Tests

`tests/Unit/Analytics/` (user agents, source groups), `tests/Feature/Analytics/MonthlyReportTest.php` (visits, sources once per visit, days / weekdays / hours, comparison, history, months, tracking), `SearchConsoleSyncTest.php` (the signed sign-in, every breakdown, paging, re-pull replaces, merging, not connected, failures shown, the admin breakdown). `frontend/app/utils/analyticsReport.test.ts`.
