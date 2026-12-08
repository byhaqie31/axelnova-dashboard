# Feedback & Reviews

Client feedback pipeline: a token-gated public form, an admin moderation
module, and a consent-gated testimonial wall on the public site. One review
per order, nothing auto-publishes, and the client's words never appear
publicly without their explicit permission.

**Consent stays opt-in — deliberately never compulsory or pre-ticked.** The
form promises *"Nothing is published without your permission"* and the wall
says *"published only with each client's permission"*; a consent the client
can't refuse would make both untrue (and costs honest reviews). We make
saying yes easy instead — name prefilled, live card preview (below).

---

## Data model

One table — `feedback` (soft-deletes). `ORDERS ||--o| FEEDBACK : "reviewed by"`.

| Group | Columns | Notes |
|---|---|---|
| Identity | `reference_code` | `AXNF-YYYY-NNNN`, minted by [`ReferenceCodeGenerator`](../../backend/app/Support/ReferenceCodeGenerator.php) via `DocumentType::Feedback` — same atomic lock/transaction path as every AXN code, own yearly counter |
| Anchor | `order_id` (unique, nullable), `client_id` | One feedback per order; NULL allowed so admin can log standalone feedback. `client_id` is denormalised for display |
| Access | `public_token` (48 chars, unique) | The only credential for the public page — `Feedback::mintToken()` (uniqueness-checked `Str::random(48)`) |
| Snapshot | `name`, `email`, `project_label` | Display copies taken at create time (from the order's client in request mode) |
| Scores | `overall` (1–5), `rating_design` / `rating_communication` / `rating_delivery` / `rating_value` (1–5), `nps` (0–10) | `overall` is the only required score. Accessors: `average_rating` (mean of non-null dimensions, 1dp), `nps_bucket` (`promoter` ≥9 / `passive` 7–8 / `detractor` ≤6) |
| Text | `praise`, `improve` | "What we got right" / "where to improve", max 2000 chars each. **`praise` is compulsory** on every client submission and every admin log-mode entry (since 2026-12) — it's the quote the wall prints. `improve` stays optional. Older rows may still have no praise |
| Consent | `publish_consent`, `attribution_name`, `attribution_role` | Consent on ⇒ **attribution name required** on every writer (client form, admin log mode, admin edit); switching consent on in the admin also needs a quote on the row. Role optional |
| Lifecycle | `status`, `source`, `featured`, `sort_order` | See below. `source`: `admin` for both admin create modes; `self_serve` is the default reserved for a future public-initiated flow |
| Audit | `submitted_at`, `reviewed_at`, `published_at` | Submit locks resubmission; first admin open of a pending row stamps `reviewed_at`; first publish stamps `published_at` (kept across archive → republish) |

## Status lifecycle — nothing auto-publishes

```
pending ──→ approved ──→ published
   │            │            │
   └────────────┴────────────┴──→ archived (any time)
```

- Client submissions **always** land (and stay) `pending` — an admin reviews
  every word before anything is visible.
- **Publish gate — nothing is published only to be hidden.** A published
  review must be one the wall can show: `publish_consent` + `attribution_name`
  + `praise` ([`Feedback::wallBlockers()`](../../backend/app/Models/Feedback.php)
  lists what's missing). Enforced server-side in
  [`Admin\FeedbackController::guardTransition()`](../../backend/app/Http/Controllers/Api/V1/Admin/FeedbackController.php)
  on **both** write paths (`POST /status` and `PUT`) — 422 naming what's
  missing, plus a `missing` array. `PUT` judges what the save **changes**,
  on the row as the save would leave it: publishing needs a complete review,
  and a review the homepage shows can't be edited off it in place (consent
  off, name cleared) — archive it first. Legacy published-but-hidden reviews
  still save, so the missing name can be added.
- **The admin consent toggle is for permission given elsewhere** (WhatsApp, a
  call) — never to override a client who left it off. Switching it ON needs
  the name they approved and a quote; a consented review can't lose its name
  (`AdminFeedbackUpdateRequest::after()`). The rule judges changes only: an
  older review consented without a quote (allowed before the quote became
  compulsory) still saves — it just can't be published. Before 2026-12 the
  toggle needed neither, and three prod reviews were published
  consented-but-nameless — the wall hid them silently. Such legacy rows show
  *Hidden from homepage* in the admin list and a warning on their detail page
  saying what's missing.
- `published_at` stamps once; archive → republish keeps the original date.

## Token flow

1. Admin creates a feedback row (`mode=request`, anchored to an order with the
   client's name/email snapshotted — or `mode=general`, order-less feedback
   about the company for any client/prospect/partner, recipient fields fully
   optional) → `public_token` + `AXNF` code minted. With `send_email` on
   (default) **and an email on the row**, `RequestFeedbackJob` is queued
   (**database queue — the worker must be running**, same as quote emails);
   otherwise nothing is sent — the admin copies the `public_url` from the
   detail page's review-link card and shares it by hand.
2. `FeedbackRequestMail` (template `emails.feedback.request`) sends the client a
   CTA to `{PUBLIC_SITE_URL}/feedback/{token}`. Subject: *"How did we do? —
   quick feedback on your Axel Nova project"*. No attachments. Silently
   skipped when the row has no email.
3. The client opens `/feedback/{token}` — `layout: false`, `noindex`, in the
   sitemap exclude list. `GET /v1/feedback/{token}` returns only the shell
   (name, project label, already-submitted flag); unknown tokens 404.
   *What did we get right?* is required on every submission. Turning on *"You
   may publish my words"* prefills *Publish under this name* with their first
   name (editable, never overwrites typing) and shows a **live preview** — the
   exact home-page card (`TestimonialCard`) with their words, name, role and
   the project label.
4. `POST /v1/feedback/{token}` writes the scores **once** — a second submit is
   refused 409 (`submitted_at` is the lock). Throttled **5/hour/IP in
   production** (env-aware, own throttle group — mirrors the quote-funnel
   pattern in [routes/api.php](../../backend/routes/api.php)).

## Admin module (`/admin/feedback`, Growth group)

| Endpoint | Purpose |
|---|---|
| `GET /v1/admin/feedback` | List — search (ref/name/email), status filter, paginated, plus a `stats` block (total / pending / published / `on_wall` — what the homepage actually shows / avg overall) for the index tiles. Rows carry `wall_blockers` + `on_wall` |
| `POST /v1/admin/feedback` | Create — `mode=request` (order-anchored, client snapshotted), `mode=general` (order-less link for anyone, email optional) or `mode=log` (offline feedback, scores entered directly, born submitted). `send_email` default true; emails go out only when the row has an address |
| `GET /v1/admin/feedback/{id}` | Detail; stamps `reviewed_at` on first open of a pending row |
| `PUT /v1/admin/feedback/{id}` | Edit/moderate (attribution, label, featured, consent, sort order; status passes the same publish guard) |
| `POST /v1/admin/feedback/{id}/status` | Transition (publish needs consent + name + quote) |
| `DELETE /v1/admin/feedback/{id}` | Soft delete |

Ordering uses the shared [`SortOrder`](../../backend/app/Support/SortOrder.php)
helper (global scope) and the §12.3 pill picker in the UI — never a number
input. Scores are **read-only** on the detail page (the review is the client's
record); only attribution/label/flags are editable after creation.

## Testimonial wall

- `GET /v1/testimonials` — public, **cached 1h** under
  **`public_testimonials_v2`**. Returns only `Feedback::onWall()` rows —
  published, consented, with a non-blank attribution name AND praise —
  ordered `featured desc, sort_order asc, published_at desc`, exposing only
  the wall-safe fields: `attribution_name`, `attribution_role`,
  `project_label`, `overall`, `praise`. **The filter must live on the
  server:** `useFetch` serialises the feed into the home page's SSR payload,
  so a row the component merely hid was still public in the page source
  (with project labels that name the client). v1 filtered only status +
  consent; the key bump drops any v1 entry on deploy.
- [`FeedbackObserver`](../../backend/app/Observers/FeedbackObserver.php)
  (registered in `AppServiceProvider`) forgets that cache key on every
  save/delete, and — when the review **is or was on the wall** (publish,
  unpublish, any edit / delete / restore of a shown review) — purges the
  swr page cache via `SiteCache`, so the home page updates on the next visit.
  Moderating reviews the wall never showed doesn't purge.
- Frontend: [`TestimonialWall.vue`](../../frontend/app/components/public/TestimonialWall.vue)
  on the home page (below the mockups, above the closing CTA), rendering
  [`TestimonialCard.vue`](../../frontend/app/components/public/TestimonialCard.vue)
  — the same card the client form previews. Renders **nothing** when the
  feed is empty.

## Request trigger

Admin-initiated only ("Request from client" on `/admin/feedback/new`). The
order-completion auto-send is deliberately **not** wired — a `// TODO(feedback)`
hook sits in `OrdersController::updateStatus()` for a later pass.

## File map

- Backend: `app/Models/Feedback.php`, `app/Http/Controllers/Api/V1/{Feedback,PublicTestimonials}Controller.php`,
  `app/Http/Controllers/Api/V1/Admin/FeedbackController.php`,
  `app/Http/Requests/PublicFeedbackRequest.php` + `Admin/AdminFeedback{Store,Update}Request.php`,
  `app/Observers/FeedbackObserver.php`, `app/Jobs/RequestFeedbackJob.php`,
  `app/Mail/FeedbackRequestMail.php`, `resources/views/mail/feedback-request.blade.php`
- Frontend: `app/pages/public/feedback/[token].vue`, `app/pages/admin/feedback/{index,[id]}.vue`,
  `app/components/shared/FeedbackScale.vue`, `app/components/public/{TestimonialWall,TestimonialCard}.vue`,
  `app/data/feedbackStatuses.ts`
- Tests: `backend/tests/Feature/Feedback/FeedbackModuleTest.php` (lifecycle, publish
  gate, consent rules, feed filter), `FeedbackWallPurgeTest.php` (page-cache purge)
