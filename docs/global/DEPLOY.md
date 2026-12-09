# Deploy & Ops — axelnova-dashboard

Production runs at **https://axelnovaventures.com**. Stack lives on a Hostinger VPS (`vps` SSH alias) — backend, frontend, queue worker and scheduler in Docker via [docker-compose.prod.yml](./docker-compose.prod.yml). Public traffic arrives over a **Cloudflare Tunnel** (`cloudflared`) which hands off to system **nginx** on loopback; nginx still terminates TLS and routes to the containers. See [Edge & tunnel](#edge--tunnel) — the tunnel is not optional, the direct origin path is broken.

## Daily flow

```bash
git checkout -b some-fix
# ... commit changes ...
git push -u origin some-fix
# Open PR on GitHub → merge to main → CI auto-deploys
```

That's it. No SSH needed for deploys. Watch runs at: https://github.com/byhaqie31/axelnova-dashboard/actions

The PR triggers a build-check workflow first (builds both images to catch Dockerfile/source breakage). Merge to `main` triggers the deploy workflow which SSHes the VPS and rolls out.

## What the deploy workflow does

[.github/workflows/deploy-ghcr.yml](../../.github/workflows/deploy-ghcr.yml) on every push to `main` (the legacy build-on-VPS [deploy.yml](../../.github/workflows/deploy.yml) is manual-only, kept for rollback):

1. Build the backend + frontend images on GitHub runners and push them to GHCR
2. SSH into the VPS (`VPS_HOST` / `VPS_USER` / `VPS_SSH_KEY` repo secrets)
3. Refresh `docker-compose.prod.ghcr.yml` from `origin/main` — the only repo file the VPS runs from (images carry the code). Everything else in the VPS checkout, including `backend/.env.production`, is left alone
4. `docker compose -f docker-compose.prod.ghcr.yml pull` + `up -d --no-deps backend frontend queue scheduler`
5. Wait for entrypoint config:cache
6. `php artisan migrate --force`
7. `php artisan queue:restart` (reloads job code in worker)
8. Health-check `/up`
9. Prune dangling images
10. Tag the release — `vX.Y.Z` + a GitHub Release (see [Releases & versioning](#releases--versioning))

## Releases & versioning

Every successful deploy of `main` is one **release**, so the release count is the deploy count. [deploy-ghcr.yml](../../.github/workflows/deploy-ghcr.yml) handles it, nothing to do by hand:

1. **`version` job (first)** runs [.github/scripts/next-version.sh](../../.github/scripts/next-version.sh) on the merged commit's message. PRs are squash-merged with a conventional title, which picks the bump:

   | Merged title | Bump | Example |
   |---|---|---|
   | `feat(…): …` | minor | v1.4.2 → v1.5.0 |
   | `type!: …`, or a body containing `BREAKING CHANGE` | major | v1.4.2 → v2.0.0 |
   | anything else (`fix`, `chore`, `docs`, `refactor` …) | patch | v1.4.2 → v1.4.3 |

   With no `v*` tag yet, the first release is **v1.0.0**. The release number is the count of `v*` tags plus this one.
2. **Frontend image** gets it as build args (`APP_VERSION`, `APP_RELEASE`, `APP_COMMIT`) → public runtime config `appVersion` / `appRelease` / `appCommit` (`nuxt.config.ts`). The admin's profile menu shows **"v1.5.0 · release 12"**, linked to that GitHub Release. The image is also tagged `:v1.5.0` in GHCR. A plain `docker build` (PR build-check, local dev) reads `dev`.
3. **`release` job (last, only after `deploy` succeeds)** runs `gh release create vX.Y.Z --generate-notes`: it tags the commit and publishes a Release whose notes list the merged PRs. A failed deploy tags nothing, so the next run reuses the same version. Releases page: https://github.com/byhaqie31/axelnova-dashboard/releases.

Deploys are serialised (`concurrency: deploy-prod`), so two quick merges can't mint the same version. The legacy manual `deploy.yml` does not tag. The MCP connector has its own contract version (`CONNECTOR_VERSION`, [MCP-CONNECTOR.md](./MCP-CONNECTOR.md)), separate from these releases.

Test the bump rules locally in a throwaway repo, never against this one's tags: `git init /tmp/v && cd /tmp/v && git commit --allow-empty -m x && git tag v1.0.0 && COMMIT_MESSAGE='feat: y' <repo>/.github/scripts/next-version.sh`.

## Architecture

| Component | Where | Purpose |
|---|---|---|
| Cloudflare Tunnel | `cloudflared` systemd service, config `/etc/cloudflared/config.yml` | **Public entry point.** Dials out to Cloudflare and holds 4 QUIC connections; every hostname maps to `https://127.0.0.1:443` (`noTLSVerify`, loopback hop). Tunnel `axelnova`, id `db431d01-ce3e-4155-b929-46ea2e3bac73` |
| nginx (system) | `/etc/nginx/sites-available/axelnovaventures.com` | TLS terminator + reverse proxy, now reached from loopback by `cloudflared`. Routes `/api/*` → `127.0.0.1:8003`, everything else → `127.0.0.1:3003` |
| Frontend (Nuxt 4 SSR) | `axelnova-frontend` container | Built from [frontend/Dockerfile](./frontend/Dockerfile), port 3000 → host 3003 |
| Backend (Laravel 13) | `axelnova-backend` container | nginx + php-fpm via supervisord, built from [backend/Dockerfile](./backend/Dockerfile), port 8003 |
| Queue worker | `axelnova-queue` container | Same image as backend; runs `php artisan queue:work`. Healthcheck disabled (no HTTP server) |
| Scheduler | `axelnova-scheduler` container | Same image; runs `php artisan schedule:work` (tasks in `routes/console.php`, e.g. the hourly quote-expiry sweep). **Exactly one** — a second instance would run every task twice. Healthcheck disabled |
| MySQL | `axelnova-mysql` (shared infra at `~/infra/`) | Shared with portfolio-v2; reachable as `mysql:3306` from app containers via `axelnova-shared` Docker network |
| TLS cert | `/etc/letsencrypt/live/axelnovaventures.com/` | Let's Encrypt (ECDSA), auto-renewed via certbot timer. Covers `axelnovaventures.com`, `www.axelnovaventures.com`, `admin.axelnovaventures.com`; expires 2026-11-24. HTTP-01 renewal through the tunnel is verified working — see [ACME through the tunnel](#acme-through-the-tunnel) |

## Edge & tunnel

**Why this exists.** On 2026-08-26 the site was ~65% unreachable for cold visitors (6–23s TTFB or outright timeouts). `tcpdump` on the VPS showed Cloudflare's SYN arriving, the origin answering SYN-ACK in 0.1 ms, and Cloudflare never receiving it — **outbound packets from this VPS to Cloudflare's IP ranges are dropped by Hostinger's network.** Kernel counters at the time: `TCPSynRetrans` 4.82M, `TCPTimeouts` 5.80M. The apps, host, nginx and DNS were all verified healthy; origin served in 40 ms locally and 140 ms when reached directly.

A Cloudflare Tunnel fixes it by inverting the direction: the VPS dials **out** and holds the connection, so there are no inbound handshakes left to drop. Measured immediately after cutover: **0.17–0.26s, 0% failure**, versus 1.5–6s with a third timing out.

```
Visitor → Cloudflare edge → [tunnel, outbound] → cloudflared → nginx :443 → containers
```

DNS for `axelnovaventures.com`, `www`, and `admin` are CNAMEs to the tunnel — there is no longer an `A` record pointing at the origin IP.

### ACME through the tunnel

HTTP-01 validation works through the tunnel, but **only for hostnames nginx actually recognises**. A hostname served via a tunnel `httpHostHeader` rewrite will fail with a 404 on the challenge path, because certbot's temporary server block never matches the rewritten Host.

`www` hit exactly this: it originally rode the apex vhost via `httpHostHeader`, so `certbot --nginx` could not authenticate it. The fix was to make it real rather than disguised — add `www.axelnovaventures.com` to `server_name` in the vhost, drop the `httpHostHeader` line from the tunnel ingress, then re-run certbot. Keep it that way: if you add a hostname to the tunnel, give it a genuine `server_name` in nginx or its certificate will never renew.

```bash
sudo systemctl status cloudflared        # should be active (running)
cloudflared tunnel info axelnova         # expect 4 connections (kul/sin POPs)
sudo journalctl -u cloudflared -n 50     # connection churn / errors
sudo systemctl restart cloudflared
```

**⚠️ Real client IP.** `cloudflared` connects to nginx from `127.0.0.1`, so loopback **must** be trusted or every visitor logs as `127.0.0.1` — which silently collapses Laravel's per-IP throttles into one global bucket (the quote form's 8/hour/IP would become 8/hour for the whole site). `/etc/nginx/conf.d/cloudflare-realip.conf` therefore carries, alongside the Cloudflare ranges:

```nginx
set_real_ip_from 127.0.0.1;
set_real_ip_from ::1;
real_ip_header CF-Connecting-IP;
```

Verify after any nginx or tunnel change by hitting the site and confirming `/var/log/nginx/access.log` shows a real client IP, not `127.0.0.1`.

**⚠️ Trusted proxies — do not set this back to `*`.** [bootstrap/app.php](../../backend/bootstrap/app.php) trusts only loopback + the private/docker ranges. It used to be `trustProxies(at: '*')`, which makes Symfony treat every hop as trusted and read the **leftmost** `X-Forwarded-For` entry — and Cloudflare *appends* to whatever `X-Forwarded-For` the visitor sent, so that entry was attacker-controlled. Every per-IP throttle in the app (login 10/min, quotes 8/hour, inquiries, feedback) could be bypassed by rotating one header value. Trusting only the real hops makes Symfony walk the chain from the right and stop at the first untrusted entry.

Belt and braces, [`ResolveCloudflareClientIp`](../../backend/app/Http/Middleware/ResolveCloudflareClientIp.php) runs before `TrustProxies` and collapses the chain to `CF-Connecting-IP` when present. Cloudflare **overwrites** that header on every proxied request, so a visitor cannot forge it — which means the client IP stays correct even if the host nginx vhost is ever changed to not append `$proxy_add_x_forwarded_for`. It is only honoured when the socket peer is a private address (the container publishes on `127.0.0.1:8003`, so nothing off-host can set it).

Verify after deploy — the same forged header must **not** win a fresh rate-limit bucket:

```bash
# Rotate X-Forwarded-For twice against the same real client. The second call
# must show a DECREMENTED X-RateLimit-Remaining (same bucket), not a reset one.
curl -sD - -o /dev/null -H 'X-Forwarded-For: 9.9.9.9' https://axelnovaventures.com/api/v1/services | grep -i x-ratelimit
curl -sD - -o /dev/null -H 'X-Forwarded-For: 8.8.8.8' https://axelnovaventures.com/api/v1/services | grep -i x-ratelimit
```

**Global rate-limit floor.** `throttleApi()` in [bootstrap/app.php](../../backend/bootstrap/app.php) puts every `/api` route under the `api` limiter defined in [AppServiceProvider](../../backend/app/Providers/AppServiceProvider.php): **300/min per public IP**, **3000/min for internal traffic** (the Nuxt SSR server calls the API from inside the docker network, so every visitor to a server-rendered page shares that one source IP — a per-visitor ceiling there would throttle the whole site during a spike). The tight per-route throttles still run on top. Note this costs one cache read+write per request against the `database` cache store; moving `CACHE_STORE` to Redis is the natural next step if request volume grows.

**Rollback.** Delete the CNAMEs in the Cloudflare dashboard and re-add `A @ 187.77.151.66 Proxied` (plus `A admin`). Nothing on the VPS needs changing — nginx, Docker and the certs were never touched by the cutover. Expect the original packet loss to return.

**Still open.** The Hostinger network fault is *routed around*, not fixed — a support ticket with the tcpdump evidence is warranted. Other sites on the same box (roofly, hop, portfolio, axelnova.tech) remain on the broken path and can be added as extra `ingress` entries on the same tunnel.

## Page caching

Public marketing routes carry `swr` route rules in [frontend/nuxt.config.ts](./frontend/nuxt.config.ts): `/`, `/about`, `/company`, `/contact`, `/services{,/**}`, `/projects{,/**}`, `/collaborations{,/**}`, `/support`, `/blog{,/**}` at 300s, `/legal/**` at 3600s. This matters most for the homepage, which `await`s the projects API during SSR — without it every cold visitor waits on the backend before seeing anything.

**Production only.** The rules go through a `swr()` helper that is a no-op under `nuxt dev`: Nitro persists the cached HTML on disk (`.nuxt/cache/nitro/routes`) and keeps serving it across dev-server restarts, which hid template edits for up to five minutes. In dev every request renders fresh; verify caching against a build, never the dev server.

The cache lives in the Nuxt server process (Nitro storage), **not** at Cloudflare: the emitted `Cache-Control: s-maxage=…, stale-while-revalidate` would allow edge caching, but without a Cache Rule Cloudflare doesn't cache HTML — the live site answers `cf-cache-status: DYNAMIC` (checked 2026-09-29 and again 2026-10-12). Adding one would need its own purge (see below).

**Every cache between the database and a public page** (audited 2026-10-12, after hidden services kept showing on `/services`):

| Layer | What it holds | Lifetime | Invalidated by |
|---|---|---|---|
| **Nitro route cache** (frontend process, storage keys `cache:nitro:routes:*`) | The rendered HTML **and** the `_payload.json` of every `swr` route. The payload carries the SSR data: `/services` holds `public-services` + `quote-builder-config` (the estimator), and **every** public page holds `footer-services` — the footer lists the Live services | `swr` 300s (`/legal/**` 3600s) — see below | `POST /_cache/purge` (drops every entry) |
| Laravel `quote_builder_config_v1` (`database` cache store) | The merged quote-builder config: `GET /v1/quote-builder/config`, the quote validators, the MCP catalogue | 1h | `Cache::forget` in the catalogue observers on every save / delete |
| Laravel `pricing_config_active_v2` | The active `pricing_configs` row — its raw attributes, rebuilt into the model (the cache refuses objects, see below) | 1h | `PricingConfigObserver` |
| `GET /v1/services` | **Not cached** — a query per call, `Cache-Control: no-cache, private` | — | — |
| Cloudflare | Nothing for HTML, `_payload.json` or `/api/*` — all `cf-cache-status: DYNAMIC` (no Cache Rule). Static assets only | — | — |
| nginx (VPS) | Reverse proxy only — a response changes on the very next request, so nothing is cached there (vhost not re-inspected) | — | — |
| Browser | Pages and payloads send `s-maxage` (shared caches only) plus `Last-Modified` and no `max-age`, so a browser may reuse a `_payload.json` heuristically for ~10% of its age on in-site navigation | seconds–minutes | a reload |

**The Laravel cache holds plain data only** (Laravel 13, 2026-12-09). `backend/config/cache.php` sets `serializable_classes => false`, so a PHP object read back from the cache — an Eloquent model, a `Collection`, a `Carbon` — comes back as `__PHP_Incomplete_Class`. Cache arrays and scalars (`->all()`, `->getAttributes()`, ISO date strings); `tests/Feature/Support/CachedValuesTest.php` covers every cached path, so add a new `Cache::remember` there. Sessions are JSON-serialized for the same reason (`backend/config/session.php`).

**What the Laravel 13 deploy does once:** admins sign in again (existing sessions were PHP-serialized), and every Laravel cache entry starts cold — the framework's default cache prefix changed to `axel-nova-ventures-cache-`, so old rows are simply never read (rate-limit counters reset too). Compiled Blade views from 11.x would break every email (13 renamed the anonymous-component namespace hash); the entrypoint's `php artisan view:cache` clears them on each container start, but a dev container that skips it needs a one-off `php artisan view:clear`.

`/quote` is deliberately **not** cached (it's the inquiry form). No public endpoint prices a package any more (`POST /v1/quote-requests` was retired), so a stale page can't quote a hidden one; the admin builder and the MCP validate against the live merged config ([QUOTE_BUILDER.md](./QUOTE_BUILDER.md)).

**How `swr` really behaves** (Nitro 2.13 – 2.14, `runtime/internal/cache.mjs`; re-checked on 2.14 with Nuxt 4.7.1, 2026-12-09): an entry older than its window is still served **once more** — to the first visitor after it expired — while the page re-renders behind that request; the next visitor gets the fresh copy. There is no upper bound: on a quiet site that first visitor can get a page hours old. A cache-busting query string does render fresh (the query is part of the key), but in-site navigation loads `/<path>/_payload.json?_b=<build>` without it, and the footer on every other cached page still lists the old services. So changes rely on the purge below, not on the window.

**On-demand purge (blog + catalogue + testimonials).** A visible change must not wait on swr, so `App\Support\SiteCache` calls `POST /_cache/purge` on the frontend container ([server/routes/_cache/purge.post.ts](../../frontend/server/routes/_cache/purge.post.ts)) once, after the response. Callers:

- `BlogPostObserver` — publish, unpublish, and any edit/delete/restore of a live post (draft edits don't).
- `ServiceCategoryObserver` / `ServicePackageObserver` — any create, edit, hide, make-live, move or delete of a service or package that **is or was Live** (a package counts as Live only while its service is), from the admin or the MCP. Edits to Hidden drafts — everything the MCP connector does — change nothing public and don't purge.
- `ServiceAddonObserver` / `ServiceScopeFieldObserver` / `PricingConfigObserver` — any change (the `/services` estimator prices from them).
- `FeedbackObserver` — publish, unpublish, and any edit/delete/restore of a review that **is or was on the homepage testimonial wall** (`Feedback::isOnWall()`); moderating reviews the wall never showed doesn't purge.

It drops **every** cached page and payload (the homepage lists the latest posts, every footer lists the services; the rest just re-render on their next visit). Guarded by a shared secret — a missing or wrong token gets a 404. If either side is unconfigured it's a no-op, and a failed call is only logged (`Site cache purge failed …` in the Laravel log): the page then catches up through swr — current from the second visit after the 300s window. One-time VPS setup (secrets never go in git) — **set up in production on 2026-09-29**. Run from `~/axelnova-dashboard`; the token is generated on the server and written to both files without being printed:

```bash
cp backend/.env.production backend/.env.production.bak.$(date +%F)
cp frontend/.env.production frontend/.env.production.bak.$(date +%F)

TOKEN=$(openssl rand -hex 32)
sed -i '/^SITE_CACHE_PURGE_/d' backend/.env.production
sed -i '/^NUXT_CACHE_PURGE_TOKEN=/d' frontend/.env.production
printf '\nSITE_CACHE_PURGE_URL=http://axelnova-frontend:3000/_cache/purge\nSITE_CACHE_PURGE_TOKEN=%s\n' "$TOKEN" >> backend/.env.production
printf '\nNUXT_CACHE_PURGE_TOKEN=%s\n' "$TOKEN" >> frontend/.env.production
unset TOKEN

# env_file changes need a recreate, not a restart (DB and storage are untouched)
docker compose -f docker-compose.prod.ghcr.yml up -d --force-recreate --no-deps backend frontend
```

Check it (tinker isn't installed in the prod image, so plain PHP with the container's env) — expect `{"purged":N}`; a 404 means the tokens don't match:

```bash
docker exec axelnova-backend php -r 'echo file_get_contents(getenv("SITE_CACHE_PURGE_URL"), false, stream_context_create(["http" => ["method" => "POST", "header" => "Authorization: Bearer ".getenv("SITE_CACHE_PURGE_TOKEN"), "ignore_errors" => true]])), PHP_EOL;'
```

To rotate the token, re-run the block above. To turn the purge off, delete those lines (or restore the `.bak` files) and recreate — pages fall back to the 300s window.

## Admin host (internal only)

`admin.axelnovaventures.com` is for the admin panel, the API and the MCP connector; every public page and link uses `https://axelnovaventures.com`. The same Nuxt app answers on both hosts (one nginx vhost), so [server/middleware/admin-host.ts](../../frontend/server/middleware/admin-host.ts) (decision logic and tests in `server/utils/host/`) does two things on the admin host:

- **301 public pages** (everything under `pages/public/` — `/`, `/services/**`, `/quote`, `/blog/**`, `/partners`, `/partners/refer`, `/sitemap.xml` …) to the same path and query on the public site. GET/HEAD only — a form POST is never redirected.
- **`X-Robots-Tag: noindex, nofollow`** on every response it serves.

Everything else stays on the admin host: `/admin/**`, `/api/**` (nginx routes it to Laravel before Nuxt, and Laravel adds its own `X-Robots-Tag` on every host), `/documents/**` (the invoice-PDF fetch), `/_cache/purge`, OG images, and the signed-in `/team`, `/partners/*` and `/portal` workspaces. The hosts come from `NUXT_ADMIN_HOST` / `NUXT_PUBLIC_SITE_URL` (defaults in `nuxt.config.ts`); dev (`localhost`) is never matched.

The middleware reads `X-Forwarded-Host`, then `Host` — the nginx vhost must forward the original host (`proxy_set_header Host $host;`), or the middleware sees `127.0.0.1:3003` and does nothing (safe, but no redirect). Static files (`public/`, `/_nuxt/*`) are served ahead of server middleware and carry no header; for full coverage add `add_header X-Robots-Tag "noindex, nofollow" always;` to the admin `server_name` in the VPS vhost. Backend `public_url`s (MCP, emails) are built from `PUBLIC_SITE_URL` — keep it set to `https://axelnovaventures.com` in `backend/.env.production`.

Check after a deploy:

```bash
curl -sI https://admin.axelnovaventures.com/services | grep -iE '^HTTP|^location|^x-robots'   # 301 → https://axelnovaventures.com/services
curl -sI https://admin.axelnovaventures.com/admin/login | grep -iE '^HTTP|^x-robots'         # 200 + noindex
curl -sI https://axelnovaventures.com/services | grep -iE '^HTTP|^x-robots'                  # 200, no X-Robots-Tag
```

## OG image secret

Generated link-preview cards ([docs/frontend/OG-IMAGES.md](../frontend/OG-IMAGES.md)) are served from signed `/_og/…` URLs. The signing key is `NUXT_OG_IMAGE_SECRET`. If it's unset, the module generates a new key on every build, so each deploy would 403 every preview image already cached by WhatsApp, Facebook or LinkedIn. One-time VPS setup (run from `~/axelnova-dashboard`, **before** the first deploy that ships the cards):

```bash
cp frontend/.env.production frontend/.env.production.bak.$(date +%F)
sed -i '/^NUXT_OG_IMAGE_SECRET=/d' frontend/.env.production
printf '\nNUXT_OG_IMAGE_SECRET=%s\n' "$(openssl rand -hex 32)" >> frontend/.env.production

# env_file changes need a recreate, not a restart
docker compose -f docker-compose.prod.ghcr.yml up -d --force-recreate --no-deps frontend
```

Check it: expect `200` and `content-type: image/png`.

```bash
curl -sI "$(curl -s https://axelnovaventures.com/services | grep -o 'property="og:image" content="[^"]*"' | cut -d'"' -f4)"
``` Rotating the secret breaks already-shared preview images until each page is re-scraped, so only rotate if it leaks.

**Authenticated and per-recipient routes are deliberately excluded and must stay that way** — `/admin`, `/portal`, `/team`, `/partners`, `/quote/**`, `/feedback/**`, `/proposals/**`. Caching any of them would serve one visitor's page to another. Verify with `curl -I` that those return no `s-maxage`.

## Common ops

```bash
ssh vps
cd ~/axelnova-dashboard

# Tail Laravel log (host file — bind-mounted from container)
tail -f ~/data/axelnova-dashboard/storage/logs/laravel.log

# All container logs
docker compose -f docker-compose.prod.yml logs -f

# One service
docker compose -f docker-compose.prod.yml logs -f backend

# Artisan inside backend (no tinker in the prod image — it's a dev dependency)
docker compose -f docker-compose.prod.yml exec backend php artisan config:show mail.default

# Restart queue worker (after code changes touching jobs)
docker compose -f docker-compose.prod.yml exec backend php artisan queue:restart

# Email: send a test through the live mailer and print its email-log row
docker compose -f docker-compose.prod.yml exec backend php artisan mail:test delivered@resend.dev

# Scheduler: what's scheduled and when
docker compose -f docker-compose.prod.yml exec scheduler php artisan schedule:list

# Failed jobs
docker compose -f docker-compose.prod.yml exec backend php artisan queue:failed
docker compose -f docker-compose.prod.yml exec backend php artisan queue:retry all

# DB shell as the dashboard user (password from VPS-only env)
DB_PW=$(grep ^DB_PASSWORD= backend/.env.production | cut -d= -f2-)
docker exec -it axelnova-mysql mysql -uaxelnova_dashboard_user -p"$DB_PW" axelnova_dashboard_db
```

## Environment variables

`.env.production` files are gitignored (VPS-only). On a fresh VPS install or env change:

```bash
cp backend/.env.production.example backend/.env.production
cp frontend/.env.production.example frontend/.env.production
# edit each, replace <FILL_IN> values
chmod 600 backend/.env.production frontend/.env.production
docker compose -f docker-compose.prod.yml up -d --force-recreate
```

Required values to fill on first setup:
- **Backend**: `APP_KEY` (`base64:` + base64-encoded 32 random bytes), `DB_PASSWORD`, `MAIL_PASSWORD` (the Hostinger backup route), `RESEND_SMTP_KEY` + `RESEND_WEBHOOK_SECRET` (see [Email (Resend)](#email-resend))
- **Optional — Google Search Console** for `/admin/analytics`: `GOOGLE_SEARCH_CONSOLE_PROPERTY` + `GOOGLE_SEARCH_CONSOLE_CREDENTIALS` (base64 of a service-account JSON key). Setup and the one-time history import (`php artisan search-console:sync --from=…`): [ANALYTICS.md § Connecting it](./ANALYTICS.md#connecting-it--the-owners-steps). Unset = the Google card shows its setup steps; nothing else is affected

`SANCTUM_STATEFUL_DOMAINS` doesn't need to be set — the Sanctum stateful middleware is route-scoped to admin endpoints only ([backend/routes/api.php](./backend/routes/api.php)). Public POSTs (the quote form) don't trigger CSRF protection.

## Email (Resend)

Production sends through **Resend over SMTP** with the **Hostinger mailbox SMTP as automatic backup** (`MAIL_MAILER=failover`) — design: [EMAIL-SYSTEM.md](./EMAIL-SYSTEM.md). Hostinger mailboxes and the root MX records are untouched; inbound mail (including client replies) stays on Hostinger.

**One-time Resend setup (owner):** account → add domain `axelnova.tech` (closest region to Malaysia) → add Resend's three DNS records in Cloudflare (`resend._domainkey` TXT, `send` MX, `send` TXT — never touch the root MX / SPF / `hostingermail-*` records) → Verify → API key with *Sending access* restricted to `axelnova.tech` (that key is the SMTP password).

**Go-live order:**

1. From the VPS, confirm the SMTP endpoint is reachable: `openssl s_client -starttls smtp -connect smtp.resend.com:587 -quiet` (expect a `250` banner; Ctrl-C to exit).
2. Deploy the code with `MAIL_MAILER=smtp` still set — the email log starts recording (route `smtp`) and the scheduler starts.
3. In Resend → Webhooks, create an endpoint `https://admin.axelnovaventures.com/api/v1/webhooks/resend` with events `email.sent`, `email.delivered`, `email.delivery_delayed`, `email.bounced`, `email.complained`, `email.failed`, `email.suppressed`; copy its signing secret.
4. In `backend/.env.production`: `MAIL_MAILER=failover`, `RESEND_SMTP_KEY=re_…`, `RESEND_WEBHOOK_SECRET=whsec_…` — then `docker compose -f docker-compose.prod.ghcr.yml up -d --force-recreate --no-deps backend queue scheduler` (the entrypoint re-caches config).
5. Live checks (tinker isn't in the prod image — verify config with `php artisan config:show mail.default`, and secrets with `sh -c '[ -n "$RESEND_SMTP_KEY" ] && echo set'` inside the container):
   - `docker compose -f docker-compose.prod.ghcr.yml exec -T backend php artisan mail:test delivered@resend.dev` → the printed `route` must be `resend` (`hostinger` = Resend rejected it and the backup sent it).
   - A minute later, read the row:
     ```bash
     DB_PW=$(grep ^DB_PASSWORD= backend/.env.production | cut -d= -f2-)
     docker exec -i axelnova-mysql mysql -uaxelnova_dashboard_user -p"$DB_PW" axelnova_dashboard_db \
       -e "SELECT id, to_email, route, status, status_detail, provider_id IS NOT NULL AS resend_id FROM email_logs ORDER BY id DESC LIMIT 3;" 2>/dev/null
     ```
     → `status = delivered`, `resend_id = 1` (the webhook reached the server and the secret matches; Resend → Webhooks shows the deliveries as `200`).
   - Repeat with `bounced@resend.dev` → `status = bounced`, and the owner alert email arrives.
   - **Done 2026-10-12** — production is on `failover`, all checks passed.
6. After 1–2 clean weeks, tighten DMARC: `_dmarc.axelnova.tech` → `v=DMARC1; p=quarantine`.

**Rollback:** `MAIL_MAILER=smtp` and recreate `backend queue scheduler` — sending returns to Hostinger directly; the log keeps working.

## Manual deploy (CI fallback)

If GitHub Actions is down or you need to push without going through CI:

```bash
ssh vps
cd ~/axelnova-dashboard
git pull origin main
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec backend php artisan migrate --force
docker compose -f docker-compose.prod.yml exec backend php artisan queue:restart
```

This is exactly what the workflow script does — same commands.

## Rollback

```bash
ssh vps
cd ~/axelnova-dashboard
git log --oneline -5             # find last good commit
git checkout <sha>               # detached HEAD on the prior commit
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec backend php artisan queue:restart
```

After rollback, the next merge to `main` will redeploy whatever's on `main` — including the bad commit if you haven't reverted it. To stay rolled back, open a PR that reverts the bad commit and merge that.

DB migrations don't auto-rollback. If a bad migration is the cause:
1. Pin to prior SHA (above)
2. `php artisan migrate:rollback --step=N` to undo the offending migration(s)

## Storage and backups

`~/data/axelnova-dashboard/storage` on VPS — bind-mounted into backend + queue containers at `/app/storage`. Persists across deploys. Holds Laravel logs and any uploaded files.

Backups are not yet automated. Manual backup:

```bash
# From your laptop
rsync -av byhaqie31@187.77.151.66:~/data/axelnova-dashboard/storage/ ~/backups/axelnova-storage/
```

For database, use `axelnova-infra/scripts/` patterns or `mysqldump` directly via the shared MySQL container:

```bash
ssh vps
DB_PW=$(grep ^DB_PASSWORD= ~/axelnova-dashboard/backend/.env.production | cut -d= -f2-)
docker exec axelnova-mysql mysqldump -uaxelnova_dashboard_user -p"$DB_PW" axelnova_dashboard_db \
    > ~/backups/axelnova_dashboard_db_$(date +%Y%m%d_%H%M%S).sql
```

## Things to know

- `TrustProxies` is wired so Laravel respects `X-Forwarded-*` headers from nginx — correct client IP for per-IP rate limiting and HTTPS-aware redirect URLs. This depends on nginx resolving the real IP first; see the real-client-IP warning under [Edge & tunnel](#edge--tunnel)
- Public-form throttles are env-aware: in production quotes/referrals 8/hour/IP, inquiries 20/hour/IP (spam protection); 1000/min in non-production (dev/staging testing)
- Sanctum stateful middleware only runs on admin routes; public endpoints are pure stateless POSTs
- Branch protection on `main` means no direct pushes — every change goes through a PR
