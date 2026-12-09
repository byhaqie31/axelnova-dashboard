# Admin components

Components scoped to the admin portal only.

Rules:
- Used in 1 portal only — if used in 2+, move to `components/shared/`
- Genuine domain primitives live in `components/shared/primitives/`
- We don't wrap @nuxt/ui components as atoms — the library is our primitive layer
- Extract a shared component when used in 3+ places (rule of three)

## Components

### `components/shared/QuoteScopeFields.vue`

The reusable "pick package → modifiers → add-ons → rush → live estimate" unit,
extracted from the old public `/quote` page so the admin builder reuses the exact
same scope/pricing logic (single source of truth — `utils/pricing.ts`, wrapped by `composables/usePricingEngine.ts`).

- **Props:** `state: QuoteScopeState` (a reactive object the component mutates in place; shape + `defaultQuoteScope()` / `deriveModifiers()` / `scopeToPayload()` live in `composables/quoteScope.ts`).
- **Emits:** `update:estimate` (`EstimateResult | null`), `update:modifiers` (the derived `{key: value}` map the server re-prices with).
- Renders category cards, package cards, per-category scope inputs, add-on toggles, and the rush toggle. Branches on the real config category keys — **`web` / `dashboard` / `design-frontend` / `saas`** (the `design-frontend` branch is the fix for the legacy data-drift where the UI assumed split `design`/`frontend` slugs).
- In `components/shared/` (not `admin/`) so it could also back a future public/portal surface. Import it **explicitly** (`import QuoteScopeFields from '~/components/shared/QuoteScopeFields.vue'`) — Nuxt would otherwise auto-name it `<SharedQuoteScopeFields>`.

### `components/admin/QuotationBuilder.vue`

The admin quotation generator. Used by `pages/admin/quotations/new.vue` (create) and
`pages/admin/quotations/[id].vue` (edit while `status === 'draft'`).

- **Props:** `quotation?` (existing row → edit mode) and `inquiryId?` (prefill the client + project from an inquiry).
- **Emits:** `saved(id)`, `sent`, `accepted(orderId)` — the page wrappers handle navigation / refetch.
- Sections: **Client** (typeahead against `GET /v1/admin/clients`, or new-client fields), an optional **Draft context** card (below), a **repeatable Package & scope** block, **Quotation document** (project title, intro, editable line items, then `<AdminQuoteTermsDeposit>`: deposit as a **percentage or a fixed amount** with the effective % derived read-only, the **payment plan** — lump sum / instalment / partner — with months, monthly amount, billing day, first date, care-plan flag, a live schedule span + reconciliation against the document total, and the terms), and a sticky **sidebar** (estimate guide + line-items total + Save / Send / Accept / View-PDF).
- **Multi-package.** The Package & scope card repeats — "**＋ Add another package**" appends a `<QuoteScopeFields>` block (category → package cards → scope inputs + add-ons); each block is removable. **Rush is a single quote-level toggle** (one flag for the whole quote — it's top-level in the canonical `form_payload`, so it lives in the builder, not inside `<QuoteScopeFields>`). The sidebar shows the **summed** estimate with a per-package mini-breakdown.
- **Hydration** runs any stored `form_payload` shape (funnel, legacy admin, connector, new multi-package) through `normalizePackages()` — the TS port of the backend `FormPayloadNormalizer` (in [`composables/quoteScope.ts`](../../frontend/app/composables/quoteScope.ts)) — into one block per package; each block's **category is derived from its package via the catalog**, self-healing a connector/legacy draft that never stored a `category_key`.
- **Estimate panel** shows the **stored** `estimate_*` on load and only switches to the live recompute once a pricing input actually changes (a dirty flag) — it never silently replaces the stored number on mount.
- **Seed line items from scope** posts the packages[] to `POST /v1/admin/quotations/seed-document`, which runs the **shared backend `DocumentSeeder`** (the same service the MCP connector uses) and returns `{ document, assumptions }`; the button fills `document.items` from it (confirming first if the lines were hand-edited). Base at range midpoint, modifiers/add-ons at exact amount, a rush line if on.
- **Draft context** card (read-only, rendered only when a draft carries authoring context — chiefly a connector draft): a `created_via` badge ("Via connector"), the AI's **assumptions**, an **open-questions** pre-send checklist (checkboxes are visual-only, not persisted), and free-text **notes**.
- Saves the **canonical multi-package payload** (`packages[]` + `rush`); the backend re-prices via `PricingEngine::calculateMulti()`, resolves `service_package_id`, and the committed **`document.items`** drive the PDF (`DocumentMapper` → `DocumentData`). Import explicitly (auto-name would be `<AdminQuotationBuilder>`).
- **Deposit & payment plan.** The plan inputs (`deposit_amount_myr`, `payment_plan`, `instalment_*`, `billing_day`, `first_instalment_date`, `includes_care_plan`) are written onto `document` beside `deposit_pct` via `toDocumentKeys()` — a pct-only lump sum writes none of them, so an untouched legacy draft re-saves in its legacy shape. Live figures (fixed-wins deposit, `RM 2,700 · 18.8%`, plan total / variance, schedule dates, the detailed layout's baked panels, and the boilerplate deposit bullet realigned in the terms textarea) come from [`composables/paymentPlan.ts`](../../frontend/app/composables/paymentPlan.ts), the TS mirror of the backend `PaymentPlan` class — keep the two in sync. The read view (`/admin/quotations/[id]`, non-draft) shows a **Deposit & payment plan** card from the resource's server-derived `payment_plan` block, schedule included. See [QUOTE_BUILDER.md → Deposit & payment plan](../global/QUOTE_BUILDER.md#deposit--payment-plan--paymentplan).

### Quotation revisions — `QuotationRevisionTabs.vue`, `ReviseQuotationModal.vue`, `OrderPlanCard.vue`, `OrderRevisionTimeline.vue`

The admin surfaces of [QUOTATION-REVISIONS.md](../global/QUOTATION-REVISIONS.md):

- **`AdminQuotationRevisionTabs`** — R1 · R2 · … tabs on `/admin/quotations/[id]` (UI-STANDARDS §12.17). The page fetches `?revision=N`; a draft revision opens the builder, anything else the read view.
- **`AdminReviseQuotationModal`** — the "Revise" dialog (replaces the old in-place "Mark as Draft"): a required change reason (printed on the new revision's PDF and shown on the order timeline) and a one-line statement of what happens to the source (a sent one is withdrawn; an accepted one is superseded on the same order once the new revision is accepted). `POST /v1/admin/quotations/{id}/revisions`. Draft revisions R2+ get a **Discard** button in the builder header.
- **`AdminOrderPlanCard`** — the order's payment plan row by row (instalment / partner schedule, or a lump sum's phases) with each payment's invoice or "Issue" link — and, after a revise, its netting state: *Settled by earlier payments*, the adjustment invoice that tops it up, or due as normal. Care Plan coverage periods sit underneath with a "Bill next month" shortcut. Replaces the instalment-only card on `/admin/orders/[id]`.
- **`AdminOrderRevisionTimeline`** — the order's revision chain ("Revised to R2 — <reason> — by <user>", accepted / superseded dates), shown once an order has been revised. Overpaid / Care-Plan-changed flags render as a banner above the Payment card.

`AdminInvoiceForm` gained the `phase`, `care_plan` (a month picker bounded by the separate Care Plan period) and — edit only — `adjustment` types, and greys out anything the netting already settled.

### Deferred balance — `OrderDeferredBalanceCard.vue`, `DeferredTag.vue`

The last phase of a phased lump sum can be a **deferred balance**, paid off in any amounts with no due date ([PAYMENTS-LEDGER.md § Deferred balance](../global/PAYMENTS-LEDGER.md#deferred-balance)).

- **`AdminOrderDeferredBalanceCard`** — on `/admin/orders/[id]` under the Payment card, only when `payment_plan.deferred` is set: the phase label as authored, total / paid / remaining (`PriceTag`), a progress bar, the invoice that takes the payments (`ReferenceCode` + `AdminStatusPill`), every payment against it, and **Settle balance** → `/admin/payments/new?order_id=…&deferred=1`. The record-payment page then targets the deferred balance (its open invoice, or a "Deferred balance — issues the Phase n invoice" option for the first payment), pre-fills what is left and refuses more client-side, as the API does.
- **Record payment chooser** (`/admin/payments/new` with no `order_id` — the dashboard's "Record payment" shortcut). Asks **what** is being recorded, never which order: **Invoice payment** lists the open invoices (`GET /v1/admin/invoices?status=issued`, overdue first, searchable; outstanding amount + due line) and picking one opens the form already allocated (`?order_id=…&invoice_id=…&from=pick` — the heading names the invoice, the top link returns to the chooser); **Expense** shows `AdminExpenseForm` and lands on `/admin/spending`; **Team or collaborator** (founder-only, like Payroll — the tile is hidden for other roles and a 403 says so) loads the roster (`GET /v1/admin/payroll/roster`) on first pick, shows `AdminTeamPaymentForm` and lands on `/admin/payroll`. Full width: the choices sit three across from `md`, the open invoices in a 2 / 3-column grid. `?kind=expense|team` opens on that choice. Links that carry `order_id` (order page, invoice page, Settle balance) skip the chooser as before.
- **`AdminTeamPaymentForm`** — a one-off payment to a teammate or collaborator (bonus / ad-hoc payout / a collaborator's agreed-terms payment, outside the monthly run, `POST /v1/admin/payroll/one-time`): person (teammates first, then collaborators labelled `· Collaborator`), amount — picking a collaborator shows their **agreed terms** above it (or a link to add them) and sets the type to Project collaboration — type, optional sweep of pending task extras, note, mark-paid + date + method, the total to record. The host passes the `roster` and the card; `initialUserId` preselects someone (Payroll's per-collaborator Record payment); `cancellable` adds Cancel beside submit. Two hosts: Payroll's "Record one-time payment" dialog and the Record payment chooser's Team choice. An `@container` — fields pair up when the host is wide, stack in the dialog.
- **`AdminExpenseForm`** — the company-expense fields + submit (`POST /v1/admin/expenses`), emitting `recorded`. One form, two hosts: the Spending page's "Record spend" card and the Record payment chooser's Expense choice — the host supplies the card and decides what happens next.
- **`AdminDeferredTag`** — the neutral "Deferred" chip (hourglass), used on the builder's phase row, the plan card, the order's invoice list and the invoices list / detail. Neutral on purpose: a deferred balance is not a warning.
- Builder (`QuoteTermsDeposit.vue`): each phase row has a *Deferred* pill toggle, enabled on the **last** row only (disabled with a hint elsewhere); the flag is cleared from a row that stops being last.
- Invoices show a derived **Partially paid** pill (`invoicePillStatus()` in `paymentPlan.ts`, InvoiceResource `payment_state`) for any issued invoice with money recorded — the stored status is still `issued`.

### `components/admin/EmailHistory.vue` — the "Emails" card

Every email the dashboard sent about a record, newest first, with Resend's delivery status — feed `GET /api/v1/admin/emails` (see [EMAIL-SYSTEM.md](../global/EMAIL-SYSTEM.md)). Props: `related-type` + `related-id` (an `EmailLog::RELATED` alias — `quotation`, `invoice`, `inquiry`, `feedback`, `user`, …) **or** `email` (everything sent to an address), plus an optional `title`.

**A compact summary card for the right sidebar**, never a full-width section: the eyebrow + "N sent", a danger line ("1 email needs attention") whenever any send bounced / was marked spam / failed — counted across **every** page by the feed's `meta.problems`, so an old failure still shows — and the **latest 3** rows (type label in danger colour when it's a problem, `AdminStatusPill` from `utils/emailStatus.ts`, the time). Kept to 3 rows on purpose: the sidebars are sticky, and a long list would push the actions out of reach. **"View all N" / "View details"** opens a dialog (the `confirm-overlay` pattern, 560px, scrolls inside; a bottom sheet below `md`) with the full rows: recipient · time · who triggered it · "via Hostinger backup", the bounce/failure reason, a danger border on problems, "View email" when its content was saved (opens `AdminEmailPreview` over the dialog), and "View in Resend" while Resend still has it.

Placed **last in the page's right column**: the quotation sidebar (read view) and, for a draft, the `AdminQuotationBuilder` sidebar via its `#sidebar` slot; the inquiry, client (by address), referral (by address — everything sent to the referrer) and feedback sidebars (above Delete); the invoice page's right column under "Client & order"; and the team-user page's right column under "Personal details". Order and payment pages get it in Phase 3, when order and receipt emails exist.

The full log — every email ever sent, searchable, with status / route / audience filters — is the **`/admin/emails` page** (Logs › Emails), not this card. It reuses the same row helpers from `utils/emailStatus.ts` (`emailPillKey`, `emailRouteLabel`, `emailRelatedLabel` / `emailRelatedLink` for the "About" link). See [EMAIL-SYSTEM.md § Emails page](../global/EMAIL-SYSTEM.md#emails-page-adminemails).

### `components/admin/EmailPreview.vue` — "View email"

What an email said, as it left — feed `GET /api/v1/admin/emails/{id}/content` ([EMAIL-SYSTEM.md § Saved content](../global/EMAIL-SYSTEM.md#saved-content-email_log_bodies)). Prop `row` (an `EmailLogRow`; null = closed), emits `close`. Used by the Emails page and the `EmailHistory` "View all" dialog, for rows with `has_content`.

- **The HTML renders only in a sandboxed `<iframe srcdoc>`** — `sandbox="allow-popups allow-popups-to-escape-sandbox"`, no `allow-scripts` / `allow-same-origin`, so the email can't run code or reach the admin session; `emailPreviewDoc()` adds `<base target="_blank">` so its links open in a new tab. Never `v-html` saved email HTML.
- Header: type label + `AdminStatusPill`, subject, recipient and time. An **Email / Plain text** pill toggle when both parts exist; a shield note when `redacted` ("The one-time sign-in link was removed before saving…"); the **Attached** list (name + `formatFileSize()`), noting the file isn't kept, with a link to the record to download it again.
- A `confirm-overlay` dialog (720px, the frame `min(65vh, 720px)` tall) — a bottom sheet below `md`. Escape is caught in the capture phase and stopped, so it closes only the preview, not the "View all" dialog underneath.
- An email sent before content capture answers 404; the dialog shows the API's plain message.

### `components/admin/ClientPicker.vue`

Search-and-pick an existing client, or switch to "create a new client" fields.
Shared by `ManageClientModal` (re-link a quotation/order) and `ClientDeleteDialog`.

- **Model:** `v-model` → `ClientSelection | null` (`{ client_id }` or `{ client: { name, email, phone, company } }`, from `utils/clientSelection.ts`) — already the request-body shape the relink and client-delete endpoints accept. Validate with `clientSelectionError(sel, noSelectionMessage)` before submitting.
- **Props:** `excludeId?` — hidden from search results (the client it's already on / the one being deleted).
- State resets on mount, so render it only while the parent dialog is open.

### `components/admin/ClientDeleteDialog.vue`

Permanent client delete from the client detail page (`DELETE /v1/admin/clients/{id}`).

- **Props:** `client` (with `quotations_count` / `orders_count` / `payments_count` / `inquiries_count`; renders nothing while null). **Emits:** `cancel`, `deleted(replacementId | null)`.
- **No quotations/orders/payments:** plain confirm. **Any of those:** the founder picks a replacement with `<AdminClientPicker>` and the CTA becomes "Move N records & delete" — the backend (`ClientDeleter`) moves quotations (+ contact snapshot), orders, payments, inquiries and feedback, then hard-deletes the client so its email is reusable. Without a replacement the API returns 409 with the counts.
- §12 confirm-card pattern; destructive CTA is danger text on a ghost pill.

### `pages/admin/orders/[id].vue` — Documents panel

The order detail page carries the **invoice/receipt builder**. A "Documents"
card lists the order's issued documents (number, type, total/paid, status,
issued date, View-PDF link) and an **issue form** — type (invoice/receipt),
amount paid, payment method, payment ref — that `POST`s to
`/v1/admin/orders/{order}/documents`. Issuance freezes a `DocumentData` snapshot
(`DocumentIssuer`) and assigns a derived number (`INV-`/`RCP-` + quote ref); the
panel refetches the order to show the new row. View-PDF opens the public
`pdf_path` (`/api/documents/{token}/pdf`). Issuance is **manual** — issue the
invoice when the deposit/full payment lands, the receipt on full payment. Full
pipeline: [DOCUMENT-GENERATION.md](../global/DOCUMENT-GENERATION.md).

### Referrals / Inquiries pages

**Inquiries vs Collaborations.** One `inquiries` table, two admin homes split by
`origin`: Sales › Inquiries lists quote + contact leads (the API's default
with no `origin`); Partners › Collaborations lists the /collaborations leads
(`partner`, `collaboration`). The detail screen is one component,
`components/admin/InquiryDetail.vue` (`<AdminInquiryDetail :inquiry-id section="sales|collaborations">`),
mounted by `pages/admin/inquiries/[id].vue` and `pages/admin/collaborations/enquiries/[id].vue`;
opened under the wrong section it `navigateTo(…, { replace: true })`s to the right
one, and its Back link returns to the partner's page / the Applications tab / the
sales list. Partnership applications hide the Quotation panel (not a sale).
`components/admin/CollabEnquiries.vue` (`<AdminCollabEnquiries origin :partner-id empty-text>`)
is the self-fetching list both Collaborations views use (status filter, table/cards,
pagination). See [COLLABORATIONS.md § Admin](../global/COLLABORATIONS.md#admin-partners--collaborations).

`pages/admin/inquiries/{index,[id]}.vue` follows the standard list+detail
pattern (UI-STANDARDS §12): `AdminExpandingSearch`, `AdminStatusFilter`,
desktop table + mobile cards, status-pill button group, sticky action
sidebar. New status-pill tokens were added in `main.css` + `AdminStatusPill.vue`:
`qualified`, `converted` (referrals); `reviewing`, `quoted`, `archived` (inquiries);
`draft`, `sent`, `declined`, `expired` (quotation lifecycle).

**`pages/admin/referrals/index.vue` — the Referrals hub.** Merges the old
standalone `/admin/referral-partners/{index,[id]}` pages in as a "Referrers"
tab alongside "Referrals" (Task 2 of the portal restructure — both tables
(`referrals`, `referral_partners`) and their backend endpoints are unchanged;
this was a UI-only merge). Two new patterns established here, documented in
UI-STANDARDS §12.12–§12.13:

- **Tabs** — a query-param pill tab group (`?view=referrers|referrals`,
  default `referrers`). See §12.12.
- **Referrer detail** — opens as a **slideover** from the Referrers tab
  instead of navigating to a separate page (Qie can promote it back to a full
  page later if it outgrows the panel). Includes the approve / reset-passcode
  actions the old detail page had, funnelled through the same confirm-dialog
  as the list row's quick actions. See §12.13.
- `pages/admin/referrals/[id].vue` (a referral **submission**, not a
  referrer) is unchanged — it stays a full page. Its "All referrals" back-link
  now points at `/admin/referrals?view=referrals` (not the bare hub URL,
  which defaults to the Referrers tab).
- First real adoption of the `shared/primitives/StatusPill` domain primitive
  (`type="referral"` / `type="referral_partner"`) and of `ReferenceCode` /
  `DateRange` from the same folder — see §7 "Domain primitives". The dense
  desktop table's "Code" column keeps its existing plain mono badge rather
  than `ReferenceCode`'s copy-button treatment, reserved for the slideover's
  more spacious detail context.

**Inquiry → quotation (build _or_ link).** On `inquiries/[id].vue`, an unquoted
inquiry offers two paths: **Build new quotation** (the builder, prefilled — see
`QuotationBuilder` `inquiryId` above) or **Link existing quotation** via
`AdminLinkQuotationModal` (`components/admin/LinkQuotationModal.vue`) — a searchable
picker over `GET /v1/admin/quotations` (`include_accepted=1`, so any quote is
linkable). Linking `POST`s `/v1/admin/inquiries/{inquiry}/quotation` (sets
`quotation_id`, status → `quoted`); the sidebar then shows the linked quote plus an
**Unlink** action → `DELETE /v1/admin/inquiries/{inquiry}/quotation` (clears the link,
status → `reviewing`). Building still links on save via `QuotationsController@store`.
The `inquiries.quotation_id` FK is one-to-many by design (a quote can cover related
inquiries) — no uniqueness guard.

### `pages/admin/mockups.vue` — Mockups page

A dedicated page (sidebar: Overview → Mockups, right below Dashboard) listing
**every** public client prototype from the registry at
`https://axelnova.my/projects/registry.json` (CORS-open, fetched client-side on
mount; fetch/filter/sort/fallback live in `composables/useMockupRegistry.ts`,
shared with the public landing showcase — the page passes `limit: Infinity`
where the landing keeps the featured six).

- Excludes any registry row with `internal: true` (admin-only mockups must never
  render), sorts by `updatedAt` desc.
- Each card links to `https://axelnova.my/{slug}/` in a new tab; an **Open
  listing** button in the header links to `https://axelnova.my/projects/`.
- Card accent comes from the registry's `tint {h, c}` → `hsl(h, c*400%, 55%)`,
  applied as a soft wash on the icon chip (full strength for the icon only).
- Registry statuses reuse the `AdminStatusPill` vocabulary (`in-review` → `reviewing`,
  `approved` → `accepted`) so `main.css` pill tokens stay the single source of truth.
- If the live fetch fails, a frozen 6-item snapshot renders instead — the page
  never breaks. Empty registry → quiet empty state; loading → shimmer skeleton
  (disabled under reduced motion).

### Sidebar modules (`layouts/admin.vue` + `components/admin/NavModules.vue`)

Every nav group in `data/adminNav.ts` is a **module**: one row with its own
icon (`NavGroup.icon` — Overview `house`, Sales `hand-coins`, Billing
`credit-card`, Growth `trending-up`, Partners `heart-handshake`, Catalog `store`,
Workspace `building-2`, Logs `scroll-text`, Pages `square-arrow-out-up-right`) that opens its pages below like a dropdown. **Only one
module is open at a time** — opening one folds the rest — so the rail always
fits the viewport: no long scroll, nothing hidden behind a "View more" (the
old launchpad, pins and the `axn_admin_nav_pinned` / `axn_admin_nav_groups`
cookies were removed in Dec 2026; leftover cookies are simply ignored).

- **Which one is open.** The layout owns a single `openGroup` label (`null` =
  all folded) for the desktop rail. It starts on
  the module that holds the current page and moves to it again on every
  navigation. It's derived from the route, not stored, so SSR renders the same
  open module the client hydrates — no flash.
- **Clicking a module** only opens / folds it — it never navigates. Clicking
  the open one folds it.
- **Where you are.** The active page carries the accent (accent-soft fill +
  accent text). Its module gets stronger text and an accent icon; if you fold
  that module, the module row itself takes the accent-soft fill so the "you
  are here" cue never disappears.
- **Pages** sit under a hairline guide line that runs down the centre of the
  module icon, label-aligned with the module text, no icons (the module icon
  already says what the group is).
- **Motion.** The panel animates its height with the `grid-template-rows:
  0fr → 1fr` trick (0.24s); the chevron turns from right to down. Folded panels
  stay in the DOM for the animation but are `inert`, so their links leave the
  tab order. Both transitions are off under reduced motion.
- **Collapsed rail (68px).** One icon per module. Hovering names it
  (`.admin-nav-tooltip`); clicking opens a **flyout** beside the rail (UPopover,
  `.admin-nav-flyout`) with the module name and its pages, icons included. One
  flyout at a time; it closes on navigation, Esc or a click outside. The module
  icon holding the current page is accent-filled. The tooltip is bound to a
  wrapper `<div>`, not the button, so the two triggers don't fight over it, and
  it's disabled while that module's flyout is open.
- **Pages** (the last module) holds the other surfaces — Website, Team
  workspace, Partner sign-in — which used to be pills in the desktop header.
  Its items carry `external: true` (new tab) or `action: 'team'` (the Team
  sign-in exchange), show a ↗, and are never "active" (`opensElsewhere()`).
  Every nav renderer draws items through `components/admin/NavLink.vue`
  (`<AdminNavLink :item>`), which picks the element: an in-admin `NuxtLink`, a
  new-tab link, or a button that runs the action.
- **Phones** don't get the sidebar — see Phone navigation below.

Classes live in `main.css` (`.admin-nav-module`, `.admin-nav-panel*`,
`.admin-nav-subitem`, `.admin-nav-flyout*`); see UI-STANDARDS.md § 12.9.
The team sidebar (`layouts/team.vue`, two small groups) keeps the older
section-label list.

### Phone navigation (`layouts/admin.vue` below `md`, `MobileTabBar`, `MobileSectionPanel`, `pages/admin/more.vue`)

Below `md` the admin works like an installed app (Dec 2026; replaced the
hamburger drawer). Four parts:

- **Floating bottom bar** (`components/admin/MobileTabBar.vue`). Five tabs:
  **Dashboard** (`house`, lit on `/admin` only), **three modules** and
  **More**. The three are picked per device in Settings (below); with no pick
  they're the modules marked `mobileTab: true` in `data/adminNav.ts` — **Sales,
  Billing, Growth**, the ones the founder works in most from a phone.
  `utils/mobileTabs.ts` resolves the pick (vitest-covered): Overview and Pages
  can't be picked (`noMobileTab`), unknown / hidden labels drop out and empty
  slots top up from the defaults, so a stale cookie can't break the bar. Icon
  over label; the active tab takes the accent-soft fill. Each module remembers the
  last page used in it (full path, filters included, in memory — a reload
  starts fresh), so its tab brings you back there. The tab you're already on
  pops back to its list page from a detail page, and just scrolls to the top
  when you're on that list page. **More** is lit on `/admin/more` and on any
  page whose module isn't in the bar (Mockups and Announcements included —
  only the Dashboard itself has its own tab). The bar floats 12px off the
  edges (or above the home indicator, `env(safe-area-inset-bottom)`), is
  capped at 520px wide, and sits at z-30 — under every modal, bottom sheet and
  slide-over.
- **Header** (phone block of the layout's topbar): logo → Dashboard on the
  left, the **current module** centred, the light / dark button on the right.
  There is no profile button — the account lives on More. The page names
  itself in its own `<h1>`; the header only says which module you're in. On a
  page from a module outside the bar the logo becomes a **back arrow to More**
  (not on the Dashboard, which is home). `/admin/more` shows a plain "More".
- **Section panel** (`components/admin/MobileSectionPanel.vue`). Tapping the
  module name drops its pages out of the header as one surface with it (the
  header drops its hairline while open): icon-tile rows, the current page
  ticked in the accent, a grabber at the bottom. It unrolls with a top-down
  clip (0.32s exponential ease-out) over a dimmed page and closes on a page
  tap, the grabber, the dimmed area, Esc or any navigation. It's rendered
  outside the sticky header, whose backdrop-blur would otherwise contain its
  fixed layers.
- **More page** (`/admin/more`). A page search (module names match whole
  modules; "No page called …" when nothing does), the account card (name,
  email, Founder) with a **Settings** row under it, every module as a grouped
  list (uppercase label + rounded list, inset hairlines from the label —
  Pages last, its rows ending in ↗), **Sign out** (danger) and the live
  release (`useAppRelease()`, shared with the desktop profile menu). On a
  desktop the page still works, but the sidebar already covers it.

Classes in `main.css`: `.admin-tabbar` / `.admin-tab` (+ `.admin-tabbar-preview`),
`.admin-header-icon`, `.admin-section-btn` / `.admin-section-chevron`,
`.admin-drop*`, `.admin-menu-row*` / `.admin-menu-list` / `.admin-menu-label`,
`.admin-search`. Pages keep their `pb-24` on phones, which clears the bar;
`<main>` adds 1rem plus the safe-area inset.

### Settings (`pages/admin/settings.vue`)

`/admin/settings` — preferences **for this device**, reached from the desktop
profile menu (above Sign out) and the More page's Settings row.

- **Phone bottom bar.** A live preview of the bar (the real `.admin-tabbar`,
  in the page flow via `.admin-tabbar-preview`) over one §12.2 toggle row-card
  per module that can be picked (icon tile, module name, its pages as the
  subtitle). Exactly three: turning one off leaves a dashed "Empty" slot and
  saves nothing (the bar never drops to two); filling the third slot saves at
  once. While three are on, the others are disabled until one is turned off.
  **Reset** returns to the defaults. Saved in the `axn_admin_mobile_tabs`
  cookie (`composables/useMobileTabs.ts`) like the other admin prefs — so SSR
  renders the chosen bar with no flash — plus shared state, so the bar updates
  the moment you pick. Per device on purpose: the bar only shows on a phone.
- **Install the admin.** The admin has its own web-app manifest,
  `public/favicon/admin.webmanifest` (name "Axel Nova Admin", short name "AXN
  Admin", `start_url` and `scope` `/admin`, standalone), which
  `layouts/admin.vue` links with `key: 'manifest'` so it **replaces** the
  public site's (`nuxt.config.ts` keys that one the same way) — adding the
  admin to a home screen opens the admin, not the website. No service worker:
  nothing is cached offline. `plugins/install-prompt.client.ts` keeps Chrome /
  Edge / Android's `beforeinstallprompt` on `/admin` pages
  (`composables/useInstallApp.ts`), so the card shows: "You're using the
  installed app" when running standalone → an **Install app** button when the
  browser offers it → the Safari Share › Add to Home Screen steps on an iPhone
  or iPad → otherwise the browser-menu instructions. Rendered client-side only
  (`ClientOnly`), since none of that is known on the server.

### `components/admin/ActiveSwitch.vue`
Borderless on/off switch (+ "Active" label) for listing rows — the Active switch on `/admin/services` category headers and package rows (UI-STANDARDS §12.18). Props: `on` (the record's `active`), `label` (accessible name — what it shows, e.g. "Websites on the public services page"), `busy` (disables it while a request runs). Emits `toggle` only — the page owns the `PATCH …/active` call, any confirm, the optimistic flip and the revert on failure. Form pages keep the full toggle row-card (§12.2).

### Dashboard — `components/admin/dashboard/`
The `/admin` home: the **money strip** across the top, then a grid of `.dash-card`s (`main.css`): the **Overview** column (`lg:col-span-4`, stretched by the grid to the right column's full height so both columns end on one line) beside a right column of **What's next** over **Traffic** + **Recent inquiries**. On a phone What's next comes before the Overview (`order-*`). Each card loads on its own and shows the shared `.skeleton` placeholder (`main.css`) while it waits — never a "Loading…" line; types and sums live in `utils/dashboard.ts` (vitest-covered).

- **`MoneyStrip.vue`** — props `counts` + `stats`, like the Overview. **Contracted** (→ orders, hint: active orders) · **Collected** (→ payments, hint: % of contracted) · **Outstanding** (→ issued invoices; = `stats.pending`), with **"RM … overdue"** flagged in danger under Outstanding (→ `/admin/invoices?status=overdue`) or "Nothing overdue". Three columns from md; on a phone Contracted is a full-width lead over the other two. Hairline dividers are the grid's 1px gaps. Figures: `moneyHeadline()`.
- **`Overview.vue`** — props `counts` (`/dashboard/counts`) and `stats` (`/orders/stats`) from the page. "Where the money is": a **thin segmented bar** (no text on it — the rows below carry the figures; 2px surface gaps; "not yet billed" is the empty track; the contracted total itself lives in the money strip), then fold-away **Money** (Collected · Waiting on invoices with an overdue sub-row in danger + icon · Deferred balance · Not yet billed, each with its swatch), **Sales** and **Website** rows — every row a link to its filtered list. Hovering a money row dims the other bar segments. All groups open on a wide screen; **on a phone only Money starts open** (a folded Sales shows its new-inquiry count) — the server can't know the screen, so the phone default is CSS (`.fold-on-phone`) until mount, then real state. Split maths: `moneySplit()` (not yet billed = pending − open invoices − deferred, never below 0).
- **`WhatsNext.vue`** — `GET /dashboard/next`. Group pills (All / Money / Sales / Other, with counts; empty groups disabled) and a refresh button. **md+:** 4 cards a page with ‹ ›. A card: icon tile tinted by tone (danger / warning / accent — always with the icon and the kind label, never colour alone), kind, title, detail, amount; the whole card links to the record. **Phone:** compact rows (tone icon tile · title over "kind · detail" · amount or chevron), five at a time with **Show N more** / **Show less** at the bottom — no page arrows. Empty state: "Nothing waiting on you".
- **`Traffic.vue`** — `GET /analytics/overview?range=7d|30d`. Total + unique views, a daily bar strip (one series in `--chart-primary`, no legend) read out a day at a time: **hover** with a mouse; on a phone **drag a finger across it** (`touch-action: pan-y`, so a vertical swipe still scrolls the page; pointer capture keeps the drag past the edges; the last day stays shown, a tap on it clears it). The bar under the pointer comes from its x position (`barIndexAt()`), not per-bar hit targets. Top 3 pages (`pageLabel()` from `utils/pageLabel.ts`, shared with the analytics page), and one **Open analytics** link.
- **`RecentInquiries.vue`** — Today / 7 days / 30 days, newest six, each opening the inquiry.

### Analytics — `components/admin/analytics/`
The month-by-month `/admin/analytics` page ([ANALYTICS.md](../global/ANALYTICS.md)). Types and formatting in `utils/analyticsReport.ts` (vitest-covered); page names from `utils/pageLabel.ts`.

- **`BarChart.vue`** — one series (`--chart-primary`, 4px rounded tops, 2px gaps, baseline hairline). Props `points` (`{label, value, detail?}`), `title` (screen readers), `height`, `labelRoom` (labels thin out to fit), `current` (history: the open month stays solid, the rest step back), `selectable` (click a column → `select`). Hover (mouse) or tap (touch) a column for its readout above the plot.
- **`MeterList.vue`** — name, thin bar, count and share per row (dataviz meter list; one hue). Props `rows` (`{label, value, hint?}`), `unit`, `empty`, `limit`. Keeps the caller's order (visit length stays in bucket order).
- **`SearchPanel.vue`** — the Google Search card: tabs Searches / Pages / Countries / Devices / Discover, a 25-row table (clicks, impressions, CTR, position — no position for Discover), borderless Prev / Next, "data to … · last copied …", a red line while the last sync failed, and the setup steps while Search Console isn't connected.

### List filters on a phone — `components/admin/FilterSheet.vue`
`<AdminFilterSheet>` — phones only (`md:hidden`, renders nothing visible from md up). Every list page with filters keeps its desktop row (search · `AdminFilterMenu` · `Total | Status`) and, below md, hides the dropdown controls (`max-md:hidden`) in favour of this: **a round filter button** at the right of the search, its badge counting the filters in use, with **`Total n` on its own line below, right-aligned, sitting just above the first card** (20px under the search, 10px over the list; held in place while it loads so the list doesn't shift). The root is `display: contents`, so both are items of the page's `flex-wrap` row — keep the sheet the row's last child and the row's `mb-6` (the total pulls into it); a row with no search passes `inline-total` to keep the total on the button's line. The button opens a **bottom sheet** (Teleported to `body`, z-46 over the tab bar; scrim, grabber, page scroll locked, Esc / scrim / grabber / any navigation closes) holding the page's filters as `AdminFilterPills` groups — status first, then the page's others — applied as they're tapped; the footer's **Show n results** (the live total) only closes it, **Clear all** emits `clear`. Props: `active-count`, `total`, `title` (default "Filters"). The page owns the count and the reset (status included, unlike the desktop funnel's `clear`). `AdminFilterPills` gained a `multiple` mode (model `string[]`, an "All" pill clears it) for the quotations status set. See UI-STANDARDS §12.11.

### `components/admin/Pagination.vue`
A list's footer: a **Per page** pill group (10 / 20 / 50, the `standard-pill` active style) with the range on show ("1–20 of 27"), and **borderless Prev / Next** (label + arrow, a soft `--color-bg-secondary` fill on hover, tertiary text when disabled; 44px tall below `md`). `v-model:page` + `v-model:per-page`, plus `last-page`, `total` and optional `per-page-options`. Hidden when there is nothing to page through or resize. The page sends both to its API (`page`, `per_page`), goes back to page 1 when the size changes, and keeps the size in a cookie (`axn_admin_<list>_per_page`, SSR-safe) with a fallback when the cookie holds a size the API doesn't accept. The API must allow `per_page` `in:10,20,50`. **Live on `/admin/blog`**; the other list pages still use the bordered `btn-pill-ghost` Prev / Next and a fixed page size until they switch over.

### `components/admin/CreatableSelect.vue`
Searchable dropdown over a list of existing names that can also add a new one — the blog editor's **category** (single: `v-model` is a string, `''` = none) and **topics** (`multiple`: `v-model` is a `string[]`, checkbox rows, picked names as removable chips, `max` caps the count and greys out unticked rows). Props: `items` (the existing names), `maxLength` (the search/add input — match the backend field max), `noun` ("topic" → `Add "…"`, `3 / 10 topics`), `placeholder`. Names match **case-insensitively**: typing `cloudflare` when `Cloudflare` exists highlights the existing one instead of offering a duplicate, and a just-added name stays in the list via the model until the post is saved. Keyboard: ↑/↓ move, Enter picks (the exact match, else the Add row), Esc closes, Backspace on an empty search removes the last chip. Same token-styled popover as `AdminSelect`.

### `components/admin/BlogSectionEditor.vue` + `pages/admin/blog/[id].vue`
One section card of the blog editor: heading input, Nuxt UI `UEditor` in `content-type="markdown"` (so the stored value is plain Markdown the backend renders; toolbar = bold / italic / link / H3 / lists / quote / code — H2 belongs to the article layout), optional image URL + alt, optional pull quote + attribution, move up / down / remove (the parent owns the array). The editor page keeps the form as plain reactive state, tracks dirtiness against a saved snapshot for the leave guard, auto-slugs from the title while unpublished, and previews through `POST /v1/admin/blog/render` so the overlay (`PublicBlogArticle preview`) is exactly the public output. Helpers `templateSections()` / `parseMarkdownImport()` live in `data/blog.ts`. See [BLOG.md](../global/BLOG.md).

### `components/admin/BlogFaqEditor.vue`
The blog editor's FAQ repeater, placed below the sections (the article renders the block after the last section). `v-model` is a `BlogFaq[]` (`{question, answer}`, `data/blog.ts`) and every change emits a new array — add (disabled at `BLOG_FAQ_MAX` = 8, when the `n / 8` counter turns warning-coloured), move up / down, remove (confirms when the row has text). A plain `contact-input` question (≤ 200) and an answer textarea (≤ 1200, live counter) per row, index-keyed. No client gate: the backend trims, strips tags, drops fully blank rows and rejects a half-filled one with a readable field error ("The FAQ answer field is required when FAQ question is present."). The editor sends `faqs` on every save and passes complete pairs to `POST /v1/admin/blog/render` so the preview shows them. See [BLOG.md](../global/BLOG.md).
