# MCP Connector (quotations, blog, projects + services)

Lets Claude (claude.ai / Cowork / Claude Code) drive the **quotation pipeline** in `axelnova-dashboard` straight from a client brief, **draft blog posts**, and **draft the public catalogue** — portfolio projects, services and their packages — without giving it a login to the cockpit. Two halves:

1. **Laravel** — a scoped `/api/v1/connector/*` route group, gated by Sanctum token *abilities*, not admin role.
2. **Cloudflare Worker** — a remote MCP server at `mcp.axelnova.tech` that exposes the tools and proxies them to the Laravel API, adding the scoped bearer token server-side (Claude never sees it). Its `CONNECTOR_VERSION` (advertised as the MCP server version in the initialize handshake) tags the contract — **v6** adds the public catalogue (projects, services, packages: created Hidden, edited only while Hidden — **v6.1**: a package counts as Live only while it *and* its service are Live, `effective_visibility`) to v5's quotation revisions (revision-aware `get_quotation` / `update_draft_quotation`, the read-only `get_order`; revisions themselves are opened by the founder), v4's blog drafts and v3's read-open reads.

```
Claude (claude.ai)  ──OAuth──▶  mcp.axelnova.tech  ──Bearer CONNECTOR_TOKEN──▶  /api/v1/connector/*  (Laravel)
     (MCP client)               (Worker, connector/)                            (scoped connector surface)
```

## Guardrails — the access model (v6)

**Read everything, write drafts only, destroy only by hand.** The Sanctum token carries only `connector:read` + `connector:draft` (never `cockpit`), and each route opens exactly one ability.

**The abilities are universal, not per-module.** `connector:read` opens every module's read routes and `connector:draft` every module's draft-write routes — quotations, the blog, the catalogue, and any module added later. A new module adds routes under the existing abilities (no new ability, so **no token rotation** to ship it); its guardrails live in its controller.

- ✅ **READ everything** — the catalog, a slim **list** of ANY non-deleted quotation, and full **read-back** of ANY non-deleted quotation (whatever created it — funnel, admin, or connector) — and an order's **money view** (`get_order`, v5.1: the tally, netted plan, invoices, payments; read-only). The blog writing guide, a slim list, and the full Markdown record of ANY non-deleted blog post (draft or published). Every portfolio project, service (category) and package, **Live or Hidden**.
- ✅ **WRITE drafts only** — create a **draft** quotation; **update** a quotation's **draft revision** only — a sent / accepted revision is never edited, and a new revision of one is opened **by the founder** ("Revise" in the admin, with a change reason), never by the connector ([QUOTATION-REVISIONS.md](./QUOTATION-REVISIONS.md)). Create a blog post (**always** `draft`); **partially update** a post while it is a **draft**, refused once published (its edits would go live without the founder's preview). Create a project / service / package (**always Hidden**); **partially update** one while it is **Hidden**, refused once Live — the catalogue's Live / Hidden switch (`active`) plays the part of a post's draft status. A package is Hidden for this purpose while **it or its service** is Hidden (`effective_visibility`, v6.1).
- ❌ **never** — open a revision, send/accept a quote or a revision, **publish/unpublish** a post, make a project / service / package **Live** (or feature, reorder it, set the default service, link collaboration partners), edit service add-ons or scope fields, create orders, touch clients/payments (orders and invoices are read-only via `get_order`), or **delete** anything. Deletion and publishing are **portal-only, by hand** — there is no delete or publish tool (irreversible and public-facing actions stay human-only).

A connector token is rejected by every `/v1/admin/*` route (they demand `abilities:cockpit`); the admin cockpit token is likewise rejected by `/v1/connector/*`. **Soft-deleted quotations and posts never surface through any connector read.** (Projects, services and packages have no soft delete — a deleted one is simply gone.) Read endpoints are throttled 60/min, writes 30/min.

## Backend endpoints

| Method | Path | Ability | Throttle | Purpose |
|---|---|---|---|---|
| GET | `/v1/connector/catalog` | `connector:read` | 60/min | Merged catalog: quotable packages (key, name, tagline, price range, ETA, the modifier keys each accepts), global add-ons, rush rules, bespoke note |
| GET | `/v1/connector/quotations` | `connector:read` | 60/min | Slim list of non-deleted quotations — `status[]`, `q`, `from`/`to`, `page`/`per_page` (default 10, capped 25), newest first |
| GET | `/v1/connector/quotations/{reference_code}` | `connector:read` | 60/min | Read back ANY non-deleted quotation by AXNQ code |
| POST | `/v1/connector/quotations/draft` | `connector:draft` | 30/min | Create a draft quotation (contract below) |
| PUT | `/v1/connector/quotations/{reference_code}` | `connector:draft` | 30/min | Update the quotation's DRAFT revision (same body as draft + `reseed_document`); 422 asking the founder to revise it when there is none |
| GET | `/v1/connector/orders/{reference}` | `connector:read` | 60/min | `get_order` — read-only money view of an order, by AXNO or the AXNQ it came from (404 with a hint before acceptance) |
| GET | `/v1/connector/blog/guide` | `connector:read` | 60/min | The writing guide: voice + structure + CTA defaults (from `config/blog.php`), the two drafting modes, formats, categories/tags in use (case-deduped; a draft's category/tags are snapped to these spellings on save — `BlogTaxonomy::snap()`), section shape, FAQ rules (`faq_rules`), limits, image rules |
| GET | `/v1/connector/blog/posts` | `connector:read` | 60/min | Slim list of non-deleted posts — `status`, `q` (title), `page`/`per_page` (default 10, capped 25), newest updated first; `admin_url` + `public_url` (published only) |
| GET | `/v1/connector/blog/posts/{id}` | `connector:read` | 60/min | Full editable record (Markdown sections with ids) + URLs |
| POST | `/v1/connector/blog/posts` | `connector:draft` | 30/min | Create — always `draft` (`status`/`published_at` in the body are ignored). Image alt text required. Optional `faqs[]` — 0–8 plain-text `{question, answer}` pairs (≤ 200 / ≤ 1200) |
| PUT | `/v1/connector/blog/posts/{id}` | `connector:draft` | 30/min | **Partial** update of a DRAFT — only sent fields change; slug only if `slug` is sent; `sections` replaces the list (ids kept); `faqs` replaces the FAQ list (omitted → kept, `[]` → cleared). Published → 422 (`errors.status`) |
| GET | `/v1/connector/projects` | `connector:read` | 60/min | Slim list of every project, Live + Hidden, in public order — `visibility` (live \| hidden), `q` (name / slug), `page`/`per_page` (default 10, capped 25) |
| GET | `/v1/connector/projects/{id}` | `connector:read` | 60/min | Full project record + `visibility`, `admin_url`, `public_url` (Live only) |
| POST | `/v1/connector/projects` | `connector:draft` | 30/min | Create — always **Hidden**, unfeatured, appended to the order (`active`/`featured`/`sort_order` in the body are ignored). Slug derived from the name (suffixed `-2` …) unless sent |
| PUT | `/v1/connector/projects/{id}` | `connector:draft` | 30/min | **Partial** update of a HIDDEN project — slug only if sent; `tags` / `stack` replace their lists. Live → 422 (`errors.visibility`) |
| GET | `/v1/connector/services` | `connector:read` | 60/min | Every service (category), Live + Hidden, in order, each with slim package rows (`quote_package_key`, `quotable`) |
| GET | `/v1/connector/services/{id}` | `connector:read` | 60/min | One service + its packages' full records |
| POST | `/v1/connector/services` | `connector:draft` | 30/min | Create — always **Hidden**, never the default, appended. `icon` must be a Lucide name (`i-lucide-…`) |
| PUT | `/v1/connector/services/{id}` | `connector:draft` | 30/min | **Partial** update of a HIDDEN service. A slug change re-points its wired packages' `quote_key.category`. Live → 422 |
| GET | `/v1/connector/packages/{id}` | `connector:read` | 60/min | Full package record + its `service`, `quote_package_key`, `quotable` |
| POST | `/v1/connector/packages` | `connector:draft` | 30/min | Create in `service_id` (Live or Hidden service) — always **Hidden**, unfeatured, appended to that service. Optional NEW `quote_package_key` |
| PUT | `/v1/connector/packages/{id}` | `connector:draft` | 30/min | **Partial** update of a HIDDEN package; `service_id` moves it (appended there); `quote_package_key: null` unwires it. Live → 422 |

Backend code: `app/Http/Controllers/Api/V1/Connector/{CatalogController,QuotationDraftController}.php`, `app/Http/Requests/Connector/{DraftQuotationRequest,UpdateDraftQuotationRequest,ListQuotationsRequest}.php`, `app/Services/Connector/ConnectorCatalog.php`, `app/Services/Quoting/QuotationIndexQuery.php` (the list query, shared with the admin index). Pricing is reused verbatim from [`PricingEngine`](../../backend/app/Services/Quoting/PricingEngine.php); reference codes from [`ReferenceCodeGenerator`](../../backend/app/Support/ReferenceCodeGenerator.php). See [QUOTE_BUILDER.md](./QUOTE_BUILDER.md) for the pricing model + the connector tool contract table.

Catalogue code: `app/Http/Controllers/Api/V1/Connector/{ProjectController,ServiceController,ServicePackageController}.php` (the Live-edit refusal in `Concerns/EditsHiddenDrafts`), every record shaped by `app/Services/Connector/CatalogRecords.php`, the quote-key ownership check in [`QuotePackageKey`](../../backend/app/Services/Quoting/QuotePackageKey.php) (shared with the admin package form), slugs from `app/Support/UniqueSlug.php`, ordering via `SortOrder`. Writes are logged as `project.*` / `service_category.*` / `service_package.*` with `via: mcp_connector`.

Blog code: `app/Http/Controllers/Api/V1/Connector/BlogPostController.php`, saving through the same [`BlogPostInput`](../../backend/app/Services/Blog/BlogPostInput.php) as the admin editor (partial mode + required alt text), with the guide from [`BlogGuide`](../../backend/app/Support/BlogGuide.php). Connector writes are logged as `blog_post.created` / `blog_post.updated` with `via: mcp_connector`. See [BLOG.md](./BLOG.md).

## The MCP tools

### Quotations

| Tool | Maps to | Scope / gate | Notes |
|---|---|---|---|
| `list_catalog` | `GET /catalog` | read | **Call first.** Returns valid package/modifier/add-on keys. |
| `list_quotations` | `GET /quotations` | read (any) | Browse/filter slim rows to find a quotation without its code. No `form_payload`/`document`. |
| `get_quotation` | `GET /quotations/{ref}[?revision=N]` | read (any) | Full read-back of ANY quotation by reference code: `family` (status, current / open / draft revision numbers), `current_revision`, `revisions[]` (number, status, estimate, dates, change_reason), and the working revision's full record (named in `revision`; `?revision=N` for another). |
| `create_draft_quotation` | `POST /quotations/draft` | write | Creates a DRAFT only. Single-package (`package_key`), multi-package (`packages[]`), bespoke (`line_items`), or `detailed`. |
| `get_order` | `GET /orders/{reference}` | read | The order's money view — `tally` (agreed total = paid + open invoiced + deferred balance + still to bill; `deferred_balance_myr` (v6.4), `over_billed_myr`, `overpaid_myr`, `tallies`), the plan with each payment's invoice and netting state, every invoice (status, `void_reason`, revision), payments, Care Plan periods, revisions. No public PDF tokens. Use it to confirm an order tallies after a revision is accepted; issuing / editing invoices stays in the admin. |
| `update_draft_quotation` | `PUT /quotations/{ref}` | write · **gate: draft revision** | Re-specifies + re-prices the family's draft revision — R1 before it is sent, or a revision the founder opened with "Revise". Refused 422 when none is open (the message asks the founder to revise it). `reseed_document` controls document regeneration. |

There is deliberately **no delete tool** — deletion is portal-only (`DELETE /v1/admin/quotations/{id}`, soft delete, blocked 409 when an order is attached).

### Blog

| Tool | Maps to | Scope / gate | Notes |
|---|---|---|---|
| `get_blog_guide` | `GET /blog/guide` | read | **Call first** before writing or revising — voice, structure, modes, formats, taxonomy, section shape, `faq_rules`, limits, image rules. |
| `list_blog_posts` | `GET /blog/posts` | read (any) | Find a post's id. Slim rows. |
| `get_blog_post` | `GET /blog/posts/{id}` | read (any) | Full Markdown record (sections, `faqs`, …) — read before updating. |
| `create_blog_draft` | `POST /blog/posts` | write | Always a DRAFT. Optional `faqs` (0–8 plain-text pairs → the article's FAQ block + `FAQPage` schema; 3–6 real questions, answered directly). Returns `admin_url` for the founder to preview + publish. |
| `update_blog_draft` | `PUT /blog/posts/{id}` | write · **gate: draft** | Partial patch; `sections` and `faqs` each replace their list when sent (`faqs` omitted = kept, `[]` = cleared). Refused 422 once published. |

### Projects, services & packages (v6)

The public catalogue — `/projects` and `/services`. Every record carries `visibility` (`live` = on the public site, `hidden` = admin only), an `admin_url` (admin host), and a `public_url` while Live (the public site, `PUBLIC_SITE_URL` — never the admin host). **Everything is created Hidden and editable only while Hidden** (a Live row → 422 `errors.visibility`, asking the founder to hide it first or edit it in the admin). Nothing can make a row Live, feature or reorder it, or delete it.

**Packages: effective visibility (v6.1).** A package's `visibility` is its **own** flag; it also carries `effective_visibility` — `live` only while **both** the package and its service are Live. That one rule (`ServicePackage::isEffectivelyLive()`, with the `effective_visibility` accessor) drives the package's `public_url`, `quotable` and the edit guard, so they can't drift apart:

| Package flag | Service | `effective_visibility` | `update_package_draft` |
|---|---|---|---|
| live | live | `live` | 422 `errors.visibility` |
| live | hidden | `hidden` | ✅ — saved, still not public, not quotable |
| hidden | live | `hidden` | ✅ |
| hidden | hidden | `hidden` | ✅ |

A **move** (`service_id`) is refused when it would publish the package — a Live-flagged package into a Live service → 422 `errors.service_id`. No edit ever changes either flag; the founder still makes things Live. When the founder switches a Hidden service on in the admin, a confirmation states how many of its packages that publishes, and the services list badges an active package inside a hidden category **Hidden via service**.

| Tool | Maps to | Scope / gate | Notes |
|---|---|---|---|
| `list_projects` | `GET /projects` | read (any) | Slim rows. `status` is the **build stage** badge (live / soon / wip / planning) — **not** visibility. |
| `get_project` | `GET /projects/{id}` | read (any) | Full record — read before updating. |
| `create_project_draft` | `POST /projects` | write | Hidden, unfeatured, last. `name`, `description`, `long_description`, `status` required; cover only a founder-supplied URL or `/previews/<slug>.webp`. |
| `update_project_draft` | `PUT /projects/{id}` | write · **gate: Hidden** | Partial patch. |
| `list_services` | `GET /services` | read (any) | Every service with its packages — ids, prices, `visibility`, `effective_visibility`, `quote_package_key`, `quotable`. |
| `get_service` | `GET /services/{id}` | read (any) | A service + its packages' full records. |
| `create_service_draft` | `POST /services` | write | Hidden, last, never the default. `name`, `icon` (Lucide), `description` (Markdown: **bold**, *italic*, paragraphs, `- ` / `1. ` lists — `/services` renders it formatted; links, headings and code show as plain text). |
| `update_service_draft` | `PUT /services/{id}` | write · **gate: Hidden** | Partial patch. |
| `get_package` | `GET /packages/{id}` | read (any) | Full card + its service + quote wiring + `effective_visibility`. |
| `create_package_draft` | `POST /packages` | write | Hidden, unfeatured, last in its service (which may itself be Hidden). Optional `quote_package_key`. |
| `update_package_draft` | `PUT /packages/{id}` | write · **gate: effectively Hidden** | Partial patch while the package **or its service** is Hidden; `service_id` moves it (refused if the move would publish it); `quote_package_key: null` unwires it. |

#### Services & packages

In connector language a **service** is a `service_categories` row (Web, Dashboard …) and a **package** is a priced card inside it (`service_packages`). The add-ons and scope fields that price the quote builder stay admin-only.

**Wiring a package to the quote builder.** `quote_package_key` sets `quote_key.package`; `quote_key.category` is always the package's service slug (kept in step when the package moves, or a Hidden service's slug changes). Rules, all 422 with a message naming the problem:
- the key is **snake_case** and **new** — not held by any other package row (**Live or Hidden** — the engine resolves keys on hidden rows too, so a duplicate would silently re-point quotes; the message names the holder) and not a legacy `pricing_configs` `base_packages` key (the admin may take one over on purpose; the connector may not). A package keeps its own key on update;
- a wired package needs `price_max_myr` (the engine prices a min–max range), and `price_max_myr ≥ price_min_myr` always.

A wired package is `quotable` (in `list_catalog` and the admin builder) only once **both it and its service are Live** (`effective_visibility = live`). The engine's `base_packages` price map follows the same rule (`ServicePackage::effectivelyLive()`), so an effectively Hidden package is never priced — not even by key — and a connector edit to one never touches pricing. While a service is hidden, an existing quote that uses one of its packages can't be re-saved in the admin builder (422 on the key) until the service is Live again — the same as hiding the package itself. It then picks up its service's scope fields that apply to every package; per-package scope fields are set in the admin. See [QUOTE_BUILDER.md](./QUOTE_BUILDER.md).

**Two drafting modes** (in both write tools' descriptions and the guide's `modes`): asked to **write** about a topic → Claude writes in the founder's voice following the guide's structure; given the founder's **own text** → Claude keeps the wording verbatim, only arranges it into title / excerpt / sections and fills the missing metadata (alt text, format, category, tags, SEO), rewrites only when asked, and reports any change. Images are **only** URLs the founder supplied (no image search). There is no publish, unpublish, or delete tool.

### Draft request contract

```jsonc
{
  "client": { "name": "…", "email": "…", "phone": null, "company": null },  // name + email required

  // Single-package sugar (a convenience for a one-entry packages[]):
  "package_key": "web_business" | null,          // null = fully bespoke
  "modifiers": { "cms": true, "extra_page": 7 }, // only with the top-level package_key; keys must be valid for it
  "addon_keys": ["seo"],                          // only with the top-level package_key

  // OR the canonical multi-package shape (mutually exclusive with the sugar above):
  "packages": [
    { "package_key": "web_business", "modifiers": { "cms": true }, "addon_keys": ["seo"] },
    { "package_key": "dash_starter" }
  ],

  "rush": false,                                  // one flag for the whole quote
  "line_items": [                                 // REQUIRED (non-empty) when there is no package (bespoke)
    { "label": "Custom booking engine", "description": "…", "amount_myr": 12000 }
  ],

  // OR a rich, self-priced DETAILED proposal (mutually exclusive with package/packages/line_items):
  "detailed": {
    "subtitle": "Website quotation",
    "deposit_pct": 50,                           // whole % (legacy) — OR a fixed amount, which wins:
    "deposit_amount_myr": 2700,                  // fixed deposit in ringgit; the effective % is derived, never stored
    "payment_plan": "instalment",                // lump_sum (default) | instalment | partner (setup + monthly × 24)
    "instalment_months": 12,                     // instalment / partner (partner defaults to 24)
    "instalment_amount_myr": 970,                // the monthly figure; deposit + months × monthly should equal Σ sections
    "billing_day": 20,                           // 1–28, default 20
    "first_instalment_date": "2026-11-20",       // Y-m-d; omit → first billing day after issue
    "includes_care_plan": true,
    "sections": [                                  // the priced scope; quote total = Σ every row's amount_myr
      { "title": "Design", "rows": [ { "title": "Brand + UI", "detail": "…", "amount_myr": 3500 } ] }
    ],
    "included": [ { "eyebrow": "SEO", "items": ["…"], "columns": 2 } ],   // "What's included" groups
    "options":  [ { "badge": "OPTION A", "title": "Standard", "amount_myr": 13000, "recommended": true } ], // option cards
    "care":     [ { "label": "Basic", "detail": "…", "amount_myr": 250, "period": "month" } ]   // care plan
  },

  "project": "Brand website — design & build",    // optional: document title on the PDF (any mode)
  "intro": "A fast, clean marketing site.",        // optional: lead-in under the title (any mode)
  "locale": "en",                                  // optional (v4.2): PDF template-chrome language, en (default) | bm — never the content
  "assumptions": ["…"],                            // the AI's guesses — for admin review
  "open_questions": ["…"],                         // what to confirm with the client
  "notes": "…"
}
```

**Priced path (a package is set).** Each package is re-priced through the same `PricingEngine` as the admin builder; a multi-package quote **sums** the per-package min/max and takes the **longest** ETA. Each package's flat `modifiers` map is split onto the engine's two inputs — admin-managed **scope fields** → `scope_values`, legacy JSON **modifiers** → `modifiers` (a scope field wins over a legacy key of the same name). Add-ons are persisted as `quotation_addons` rows. The draft is stored in the **canonical multi-package `form_payload`** (`packages[]` with resolved `service_package_id`, top-level `rush`, grouped `breakdown`, `source_meta.created_via`) and a **seeded `document`** — see [QUOTE_BUILDER.md](./QUOTE_BUILDER.md). Because the document is seeded (via the shared `DocumentSeeder`), a connector draft opens fully hydrated in the admin builder and the PDF previews with real numbers. Any `line_items` ride along as **extra document lines** (added to `document.items`), never folded into the engine estimate.

**Bespoke path (no package).** `estimate_min_myr = estimate_max_myr = Σ line_items.amount_myr`; the `line_items` become the document. ETA is stored as the codebase's `0`/`week` "no ETA yet" sentinel (the columns are `NOT NULL`) and surfaced as `null` — the admin sets the real timeline. Rejected if `line_items` is empty. `modifiers`/`addon_keys`/`packages` are rejected on a bespoke quote.

**Detailed path (`detailed` set).** The connector's richest mode — a self-priced, presentation-grade proposal: grouped scope `sections` (each `rows[].amount_myr` priced), plus optional `included` tick-list groups, `options` cards, and a `care` plan. Priced from the section totals (`estimate_min = estimate_max = Σ section amounts`), NOT the engine — so `detailed` is **mutually exclusive** with `package_key`/`packages`/`line_items`. Built by [`DetailedDocumentBuilder`](../../backend/app/Services/Quoting/DetailedDocumentBuilder.php) into the same `layout: 'detailed'` `document.payload` shape the admin detailed builder produces, so it re-opens in the admin builder's detailed mode and the PDF renders the full proposal. ETA left as the `0`/`week` sentinel. `deposit_pct` defaults to 50.

**Phases & a separate Care Plan (v5, `detailed` only).** `phases: [{label, pct}]` bills a `lump_sum` by phase — any split totalling 100% (40/40/20, 50/50, 20×5 …; 2–10 phases); phase 1 is the up-front payment and the last phase takes the rounding remainder. 422 when the phases don't total 100% or are combined with an instalment / partner plan. `care_plan_monthly_myr` adds a separate monthly Care Plan (billed month by month on its own invoices). The read-back's `payment_plan` carries `phases` (with amounts) and `care_plan_monthly_myr`.

**Deferred balance phase (v6.4).** `phases[].deferred: true` marks the **last** phase as a deferred balance — the client pays it off in any amounts, whenever they can; its invoice has no due date and is never overdue. Same rules as the admin builder, each refused with a 422 on `detailed.phases` that names the fix: a lump sum only (not instalment / partner), at most one deferred phase, and only the last. Nothing is computed from it — a "30% of net profit" clause is just the phase label. `get_quotation`'s `payment_plan.phases[]` carries `deferred` (false on ordinary phases) and `deferred_phase_no`; `get_order` adds `tally.deferred_balance_myr` (what is left on it, invoiced or not — never counted in `open_invoiced_myr`), `payment_plan.deferred` (total / paid / remaining / invoice / payments) and `deferred` + `payment_state` on each invoice. See [PAYMENTS-LEDGER.md § Deferred balance](./PAYMENTS-LEDGER.md#deferred-balance).

**Deposit & payment plan (v4.1, `detailed` only).** `deposit_amount_myr` sets a **fixed** deposit that wins over `deposit_pct` (old clients sending only `deposit_pct` keep working — none of the new keys are written). `payment_plan` picks `lump_sum` (default), `instalment` (deposit on acceptance, then `instalment_months × instalment_amount_myr` on `billing_day` from `first_instalment_date`) or `partner` (`deposit_amount_myr` is the setup fee, then `instalment_amount_myr` monthly for `instalment_months`, default 24). A scheduled plan **requires** the months (instalment) and the monthly amount (422 otherwise). `deposit + months × monthly` is compared with the section total: a mismatch is **accepted** but the response message carries a `NOTE:` with the variance, and `data.payment_plan.variance_myr` reports it — the founder may round the monthly figure on purpose. The read-back (`get_quotation` / create / update responses) includes the derived `payment_plan` block (`deposit_amount_myr`, `deposit_pct_label`, `plan_total_myr`, `variance_myr`, `first/last_instalment_date`, `schedule[]`). Rules, rounding and the PDF block are documented in [QUOTE_BUILDER.md → Deposit & payment plan](./QUOTE_BUILDER.md#deposit--payment-plan--paymentplan).

**Document title / intro (any mode).** `project` and `intro` set `document.project` / `document.intro` (the quotation's title + lead-in on the PDF). Optional — the mapper falls back to a default project title when `project` is omitted.

**Document language (v4.2, any mode).** `locale` (`en`, default | `bm`) sets `quotations.locale` — the language of the PDF's **template chrome** only (section headings, table captions, row labels, footer, formatted dates). Content Claude writes (project, intro, section / row titles, included items, option cards, care rows) prints exactly as written in either locale — nothing is translated or detected. Omit on update to keep the stored choice; `get_quotation` returns `locale`. Strings live in the renderer's [locales.ts](../../frontend/server/utils/pdf/locales.ts) — see [DOCUMENT-GENERATION.md → Language model](./DOCUMENT-GENERATION.md#language-model--chrome-vs-content).

> **Shape note.** `get_quotation` still returns `line_items` (now derived from `document.items`); the old connector-only `document.line_items` key is retired but legacy rows still read back.

**Instructive validation.** Unknown package / modifier / add-on keys → **422** whose message *lists the valid keys*. The Worker passes the Laravel body through verbatim, so Claude reads the message and self-corrects. Every draft lands `status=draft`, `source=admin`, with an `AXNQ-YYYY-NNNN` reference code, and `document.created_via = mcp_connector`. The response includes the estimate and the admin URL (`/admin/quotations/{id}`).

## Minting / rotating the token

The Worker authenticates to Laravel with a scoped Sanctum token. **Rotation is one command, run locally** (needs the `vps` SSH alias and wrangler auth):

```bash
cd connector && npm run rotate-token        # 30-day token; or ./rotate-token.sh 90
```

[`rotate-token.sh`](../../connector/rotate-token.sh) mints on the VPS (`connector:token --plain` inside the prod backend container), **verifies the new token against the live catalog endpoint before touching anything**, then pipes it into `npx wrangler secret put CONNECTOR_TOKEN`. Putting a secret already restarts the Worker on a new version — the script deliberately does **not** run `wrangler deploy`, which would ship whatever code sits in your local checkout. The token never touches disk or shell history.

Manual fallback — mint on the **API host** (prod), never in CI:

```bash
php artisan connector:token                 # the sole founder, 30-day lifetime
php artisan connector:token --days=90       # longer lifetime (its expires_at)
php artisan connector:token --email=founder@example.com   # if there are several founders
```

It revokes any prior `mcp-connector` token (so re-running **rotates**), mints a new one with `connector:read` + `connector:draft` and an `expires_at` of `--days` (default **30**), and prints the plaintext **once**. Paste it into the Worker secret (below).

> **Lifetime.** The global `SANCTUM_EXPIRATION_MINUTES` cap (default **720 min = 12 h** in `config/sanctum.php` — a Phase-0 guard so leaked admin *login* tokens die fast) would otherwise kill this token half a day after minting, regardless of its own expiry. `AppServiceProvider` therefore exempts exactly the `mcp-connector` token from the global cap: its lifetime is its **own `expires_at`**. The exemption requires an explicit future expiry — a connector token minted without one falls back under the global cap. When it expires (or to rotate early), run `npm run rotate-token` from `connector/` — or the manual steps above.
>
> **Password resets leave it alone.** Using a set-up/reset link signs the account out everywhere *except* this token (`AccessLinks::redeem` — see [EMAIL-SYSTEM.md](./EMAIL-SYSTEM.md#credential-links-phase-2)): it's a machine credential minted from the VPS shell, not a login, so a founder "forgot password" never cuts Claude off. Revoke it deliberately with `rotate-token` or by deleting the row.

## Worker deploy (runbook)

From `connector/`. Steps marked ⚠️ create/rotate real infrastructure — they were **not** run during development.

```bash
cd connector
npm install

# ⚠️ 1. OAuth grant store — create the KV namespace and paste its id into wrangler.toml (kv_namespaces.id)
npx wrangler kv namespace create OAUTH_KV

# ⚠️ 2. Secrets (never committed)
npx wrangler secret put API_BASE          # e.g. https://axelnovaventures.com  (no trailing /api)
npx wrangler secret put CONNECTOR_TOKEN   # the token from `php artisan connector:token`
npx wrangler secret put ACCESS_USERNAME   # login for the OAuth gate (single-user)
npx wrangler secret put ACCESS_PASSWORD   # a strong passphrase

# ⚠️ 3. Deploy — provisions the mcp.axelnova.tech DNS record + Worker route (custom_domain in wrangler.toml)
npx wrangler deploy
```

Non-deploy checks that are safe to run any time: `npm run typecheck`, `npx wrangler deploy --dry-run --outdir=dist`.

**Local dev:** copy `.dev.vars.example` → `.dev.vars` (gitignored), then `npm run dev`. Point `API_BASE` at the dev backend (`http://host.docker.internal:8003`).

### Auth model

`workers-oauth-provider` runs the OAuth 2.1 flow (discovery, `/token`, dynamic client registration); claude.ai registers itself automatically. The security boundary is the **login gate** at `/authorize` (`src/auth.ts`): a correct `ACCESS_USERNAME` + `ACCESS_PASSWORD` (the static, single-user credential) completes the grant. No user database. If claude.ai's *advanced settings* ask for an OAuth client id/secret, leave them blank — DCR fills them in.

### Dependencies — pinned as a set

The Worker runs on `agents`' **`McpAgent`** with the **v1 MCP SDK**. `agents` names the exact SDK versions it was built against as (optional) peers, so they move together and the pins in `connector/package.json` must match the `agents` release:

| Package | Pin | Why |
|---|---|---|
| `agents` | `^0.35.1` | `McpAgent` + `McpAgent.serve("/mcp")`. `McpAgent` is marked deprecated upstream but supported; moving to `createMcpHandler` + SDK v2 is a separate migration |
| `@modelcontextprotocol/sdk` | `1.32.2` exact | `agents`' peer — one shared copy, or `McpAgent` and our `McpServer` disagree. Keep importing `McpServer` from `@modelcontextprotocol/sdk/server/mcp.js` |
| `@modelcontextprotocol/server` | `2.4.0` exact | `agents`' peer. Unused by our code, but `agents/mcp` imports it, so the **bundle fails without it** even though `tsc` passes |

To upgrade `agents`: read its peers (`npm view agents@<v> peerDependencies`), set all three in `package.json` at once, `npm install`, then run the CI connector job's checks locally (`npm run typecheck`, `npx wrangler deploy --dry-run --outdir /tmp/x`, `npm audit --omit=dev`). Installing them one at a time leaves the old `agents` holding a nested SDK copy. `wrangler` 4.172+ needs **Node ≥ 22.12** (ci.yml and deploy-connector.yml both use 22). Every PR runs the `Connector (typecheck + bundle + audit)` CI job ([SECURITY.md](./SECURITY.md#the-pr-gates)).

Upgraded 2026-12-09 (agents 0.17 → 0.35, SDK 1.29 → 1.32.2) to clear 2 critical + 12 high advisories; verified with a local `wrangler dev` run through the full OAuth flow, `initialize`, `tools/list` (22 tools) and a tool call.

## Adding it in claude.ai

1. **Settings → Connectors → Add custom connector** (Customize → Connectors).
2. **URL:** `https://mcp.axelnova.tech/mcp`
3. Connect → you'll be redirected to the connector login → enter `ACCESS_USERNAME` / `ACCESS_PASSWORD` → authorize.
4. The twenty-two tools appear — six quotation / order (`list_catalog`, `list_quotations`, `get_quotation`, `create_draft_quotation`, `update_draft_quotation`, `get_order`), five blog (`get_blog_guide`, `list_blog_posts`, `get_blog_post`, `create_blog_draft`, `update_blog_draft`), four project (`list_projects`, `get_project`, `create_project_draft`, `update_project_draft`) and seven service / package (`list_services`, `get_service`, `create_service_draft`, `update_service_draft`, `get_package`, `create_package_draft`, `update_package_draft`). Ask Claude to draft a quote; it calls `list_catalog` first, then `create_draft_quotation`. Ask it to "show pending quotes from this month" and it uses `list_quotations`; ask it to tweak a draft and it uses `update_draft_quotation`. Review everything in `/admin/quotations`. Ask it to "write a guide about X, cover image <url>" (or hand it your own text) and it calls `get_blog_guide`, then `create_blog_draft`; preview and publish in `/admin/blog`. Ask it to "add the Klinik portal to my projects" or "draft a Landing Sprint package under Websites" and it lands Hidden in `/admin/projects` / `/admin/services` for you to review and switch Live.
5. After a Worker deploy that changes the tool list, refresh/reconnect the connector so claude.ai picks up the new tools.

**Claude Code** gets the same tools through the synced **"claude.ai Axel Nova MCP"** connector when signed in with the same claude.ai account — authorize it once via `/mcp` (same `ACCESS_USERNAME` / `ACCESS_PASSWORD`).

## File map

- Backend: `app/Http/Controllers/Api/V1/Connector/*` (incl. `BlogPostController`, `OrderController` — `get_order`, `ProjectController`, `ServiceController`, `ServicePackageController`), `app/Services/Connector/CatalogRecords.php`, `app/Services/Quoting/QuotePackageKey.php`, `app/Http/Requests/Connector/DraftQuotationRequest.php`, `app/Services/Connector/ConnectorCatalog.php`, `app/Services/Blog/BlogPostInput.php`, `app/Support/BlogGuide.php`, `config/blog.php`, `app/Console/Commands/MintConnectorToken.php`, route group in [`routes/api.php`](../../backend/routes/api.php).
- Worker: `connector/src/{index,api,auth}.ts`, `connector/wrangler.toml`, `connector/package.json`, `connector/rotate-token.sh` (one-command token rotation).
- Tests: `backend/tests/Feature/Connector/ConnectorDraftTest.php`, `ConnectorBlogTest.php`, `ConnectorRevisionTest.php`, `ConnectorOrderTest.php`, `ConnectorProjectTest.php`, `ConnectorServiceTest.php`; `tests/Feature/Pricing/AdminServicePackageQuoteKeyTest.php` (the admin side of the key rule).

## Out of scope

Still no revise/send/accept/order tools (a revision is opened, sent and accepted by the founder in the admin — `create_revision` was removed in v5.2 and `send_revision` from the revisions spec is deliberately not built), no publish/unpublish tool for posts, no image search, no delete tool (portal-only), no client-management surface, no Live / feature / reorder switch for the catalogue (and no add-on, scope-field or collaboration-link tools), no multi-user OAuth. In-dashboard AI UI is a separate, API-billed phase.

## Version history

- **v6.4** — deferred balance phase: optional `deferred: boolean` on `detailed.phases[]` (create / update; last phase of a lump sum only, at most one — 422 otherwise), shown on `payment_plan.phases[]` + `deferred_phase_no`; `get_order`'s tally adds `deferred_balance_myr` (agreed = paid + open invoiced + deferred balance + still to bill), invoices add `payment_state` / `deferred`. Tool descriptions explain it. Same universal abilities — no token rotation; the Worker reports `6.4.0` once deployed (then **reconnect** to pick up the new field).
- **v6.3** — blog FAQs: `faqs` (0–8 plain-text `{question, answer}` pairs, question ≤ 200 / answer ≤ 1200) on `create_blog_draft` / `update_blog_draft` (replace-when-sent: omitted = kept, `[]` = cleared) and in `get_blog_post`; `get_blog_guide` adds `faq_rules` + the FAQ limits. Rendered as the article's "Frequently asked questions" block and `FAQPage` JSON-LD ([BLOG.md](./BLOG.md)). Same universal abilities — no token rotation; the Worker reports `6.3.0` once deployed (then **reconnect** to pick up the new field).
- **v6.2** — `public_url` (projects, services, packages, blog posts) is built from the public site (`services.frontend.public_url` / `PUBLIC_SITE_URL`), never the internal admin host; `admin_url` stays on `FRONTEND_URL`. Package records (`get_package`, `get_service`, write results) no longer carry `likes_count`. `list_catalog` prices legacy modifiers per package (`amount_by_package` — `extra_page` RM500 on `web_business`, RM800 on `web_premium`) and the payment modifiers no longer apply to the creative, audit and design-system packages (see [QUOTE_BUILDER.md § Legacy modifiers](./QUOTE_BUILDER.md#legacy-modifiers--the-live-catalogs-modifiers)). Backend-only — no Worker change or deploy (the Worker still reports `6.1.0`).
- **v6.1** — packages: `effective_visibility` (live only while the package **and** its service are Live) on every package payload (`list_services`, `get_service`, `get_package`, write results); `visibility` stays the package's own flag. `update_package_draft` edits any effectively Hidden package — including a Live-flagged one inside a Hidden service — and refuses a move into a Live service that would publish it (422 `errors.service_id`). `public_url`, `quotable` and the guard share `ServicePackage::isEffectivelyLive()`, and the engine's price map its query twin `effectivelyLive()` (a package under a hidden service is no longer priceable by key). Description-only change on the Worker (no new tools).
- **v6** — the public catalogue: `list_projects` / `get_project` / `create_project_draft` / `update_project_draft`, `list_services` / `get_service` / `create_service_draft` / `update_service_draft`, `get_package` / `create_package_draft` / `update_package_draft`. Created Hidden, partially edited only while Hidden (Live → 422). A package can be wired to the quote builder with a NEW `quote_package_key` (unique across every package row, Live or Hidden, and not a legacy pricing-JSON key — the same uniqueness now guards the admin form). Reuses the universal abilities — no token rotation; the Worker ships on merge (`deploy-connector.yml`), then **reconnect** the connector to see the new tools.
- **v5.2** — `create_revision` **removed**: opening a revision is the founder's call ("Revise" in the admin). The connector only edits a draft revision; `update_draft_quotation`'s 422 now asks the founder to revise. (`POST /v1/connector/quotations/{ref}/revisions` is gone.)
- **v5.1** — `get_order`: read-only money view of an order (tally, netted plan, invoices with void reasons, payments, Care Plan periods, revisions) so Claude can confirm an order tallies after a revision is accepted. No invoice or payment writes.
- **v5** — quotation revisions ([QUOTATION-REVISIONS.md](./QUOTATION-REVISIONS.md)): `create_revision`; `update_draft_quotation` targets the family's draft revision (422 → call `create_revision`); `get_quotation` returns `family` / `current_revision` / `revisions` and takes `revision`; list rows carry `revision_number` / `open_revision`, and `status=draft` also finds families with a draft revision open; `detailed.phases` (lump sum by phase) and `detailed.care_plan_monthly_myr`.
- **v4.2** — `locale` (en | bm) on `create_draft_quotation` / `update_draft_quotation` (any mode) and in `get_quotation`: the PDF's template-chrome language, never the content.
- **v4.1** — `detailed.deposit_amount_myr` (fixed deposit, wins over `deposit_pct`) and `detailed.payment_plan` (lump_sum | instalment | partner) with the instalment fields; the derived `payment_plan` block in read-backs.
- **v4** — blog drafts: `get_blog_guide`, `list_blog_posts`, `get_blog_post`, `create_blog_draft` (always draft), `update_blog_draft` (partial, drafts only). Reuses the universal `connector:read` / `connector:draft` abilities — no token rotation needed.
- **v3** — `list_quotations` (browse/filter), read-open `get_quotation` (any quotation, not just connector-created), `update_draft_quotation` (lifecycle-gated: pre-send drafts only, re-prices + guards the document via `reseed_document`, stamps `last_updated_via`), portal-only soft delete, read/write throttles, `CONNECTOR_VERSION` tag.
- **v2** — canonical multi-package `form_payload`, `DocumentSeeder`, detailed proposals, project/intro.
- **v1** — draft-only: `list_catalog`, `create_draft_quotation`, connector-scoped `get_quotation`.
