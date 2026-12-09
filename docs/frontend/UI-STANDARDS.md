# UI Standard — axelnovaventures.com

The design system reference for `axelnova-dashboard`. Apple-inspired premium minimalism, graphite + Apple Blue + iridescent accent moments. This document is the source of truth. Implementation lives in [`app/assets/css/main.css`](app/assets/css/main.css).

---

## 1. Design principles

1. **Clarity over decoration.** Whitespace, typography, and contrast carry the design — accents are sparse.
2. **Premium feel from the first frame.** No FOUC, no broken animations. If JS fails, content stays visible.
3. **Both modes are first-class.** Light and dark are designed together, not derived.
4. **Tokens, never raw hex.** Components consume CSS variables. New colors are added to `main.css` first.
5. **Motion expresses cause and effect.** Animations clarify hierarchy; nothing animates "just because".
6. **Accessibility is non-negotiable.** WCAG AA contrast, 44pt touch targets, reduced-motion support, visible focus rings.

---

## 2. Color tokens

All colors are semantic CSS variables defined in `:root` (light) and `.dark` (dark). Never hardcode hex in templates.

### Surfaces

| Token | Light | Dark | Use |
|---|---|---|---|
| `--color-bg` | `#FFFFFF` | `#000000` | Page background |
| `--color-bg-elevated` | `#FBFBFD` | `#161617` | Cards, raised panels |
| `--color-bg-secondary` | `#F5F5F7` | `#1D1D1F` | Section/banner background |
| `--color-bg-sunken` | `#EEEEF2` | `#0A0A0B` | Recessed inputs / wells |
| `--footer-bg` | `#F2F2F7` | `#0A0E1D` | Site footer — a soft grounding tone just under the page surface |
| `--band-tile-bg` | `#FFFFFF` | `#141B33` | A box resting on a `.band-soft` grey band (`.band-tile`) — see §7 "Story bands" |
| `--band-ink-bg` | `#0A0F1F` | `#060A16` | The one inverted `.band-ink` chapter per page — navy on the light page, sunken below the dark one |

### Text

| Token | Light | Dark | Use |
|---|---|---|---|
| `--color-text` | `#1D1D1F` | `#F5F5F7` | Body / heading |
| `--color-text-secondary` | `#6E6E73` | `#A1A1A6` | Subheadings, captions |
| `--color-text-tertiary` | `#86868B` | `#86868B` | Helper / disabled-ish |

### Borders

| Token | Light | Dark | Use |
|---|---|---|---|
| `--color-border` | `rgba(0,0,0,0.08)` | `rgba(255,255,255,0.10)` | Default hairlines |
| `--color-border-strong` | `rgba(0,0,0,0.14)` | `rgba(255,255,255,0.16)` | Buttons, hover borders |

### Brand & status

| Token | Light | Dark | Use |
|---|---|---|---|
| `--color-accent` | `#0071E3` (Apple Blue) | `#2997FF` | Primary CTA, links |
| `--color-accent-hover` | `#0077ED` | `#47A6FF` | Hover state |
| `--color-accent-soft` | `rgba(0,113,227,0.10)` | `rgba(41,151,255,0.14)` | Tinted backgrounds |
| `--color-success` | `#30D158` | (same) | Positive status |
| `--color-warning` | `#FF9F0A` | (same) | In-progress |
| `--color-danger` | `#FF3B30` | (same) | Destructive |
| `--color-rating` | `#FFCC00` (Apple Yellow) | `#FFD60A` | Filled star in a star rating (`TestimonialCard`). Rating only — never a status |
| `--color-rating-edge` | `#B8860B` | `#FFD60A` | Outline drawn over each filled star. Yellow on our light surfaces is ~1.5:1, so the light-mode edge (3.15:1 on `--color-bg-elevated`) keeps the star shape legible; dark mode needs none, so it matches the fill |

**Status pill tokens** (`--status-<key>-fg` / `-bg`, read by `.status-pill[data-status="<key>"]` and `AdminStatusPill.vue`). The quotation-revision pair:

| Token | Light | Dark | Use |
|---|---|---|---|
| `--status-superseded-fg` / `-bg` | `#A855F7` / `rgba(168,85,247,0.10)` | `#C77DFF` / `rgba(199,125,255,0.16)` | A revision a later accepted one replaced — history, not an error (same family as `viewed`) |
| `--status-discarded-fg` / `-bg` | `#86868B` / `rgba(134,134,139,0.14)` | `#A1A1A6` / `rgba(161,161,166,0.18)` | A draft revision thrown away (same neutral as `void` / `archived`) |

**Email delivery pill keys** (`AdminEmailHistory`, mapped by `utils/emailStatus.ts`). Aliases of existing tones — no new colours, and `.dark` overrides of the base tones carry through. Plain `delivered` stays the purple order hand-over, so a delivered *email* uses its own key:

| Key | Aliases | Label |
|---|---|---|
| `email_delivered` | `succeeded` (green) | Delivered |
| `delayed` | `expired` (amber) | Delayed |
| `bounced` | `failed` (red) | Bounced |
| `complained` | `failed` (red) | Spam complaint |

`sent` and `failed` reuse their existing keys.

**Invoice payment state** — `partially_paid` (label *Partially paid*) aliases `expired` (amber): an issued invoice with money recorded on it. Display-only (InvoiceResource `payment_state`); the stored status stays `issued`. No new colour. The deferred balance's *Deferred* chip (`AdminDeferredTag`) is deliberately neutral (`--color-bg-secondary` / `--color-text-secondary`) — it is a schedule fact, not a state.

### Chart series

For two-series charts (currently `/admin/revenue`). **Never reuse the status colors
for a data series** — green/orange/red are reserved for state, and a line in warning
orange reads as an alert rather than a number.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--chart-primary` | `--color-accent` (`#0071E3`) | `#2997FF` | Series 1 — the headline measure (collected) |
| `--chart-secondary` | `#D97706` | (same) | Series 2 — the comparison measure (booked) |
| `--chart-secondary-soft` | `rgba(217,119,6,0.12)` | (same) | Tinted fills / hover wash |
| `--chart-primary-tint` | `#7DB4F2` | `#1E5FA6` | A lighter (dark: deeper) step of series 1 — the dashboard money split's "waiting on invoices" beside "collected" |

`--chart-primary-tint` was checked with the dataviz validator in the 3-slot palette
it ships in (primary · tint · secondary): ΔE 20.5 protan / 21.2 normal against `#0071E3`
on white, ΔE 18.7 deutan / 19.2 normal against `#2997FF` on `#141B33` (a lighter dark-mode
tint fails the chroma floor, hence deeper). Its contrast is under 3:1 on both surfaces,
so it **only appears beside its listed figures** — never as a lone mark.

These values are **validated, not chosen by eye.** The pair clears colorblind
separation at ΔE ≈ 30 (protanopia) and ≈ 29 (tritanopia) against `--color-accent`
on both the light (`#FFFFFF`) and dark (`#141B33`) chart surfaces, plus the
lightness-band, chroma-floor and 3:1 contrast checks. The obvious brand-native pick
— accent blue against `--grad-aurora-violet` — **fails** at ΔE 3.2, which is why the
amber exists. `#D97706` is deliberately darker than `--color-warning` (`#FF9F0A`) so
a series never reads as a warning state. Re-run the check before changing either
value.

Rules that go with them:

- **One axis.** Two measures share a chart only when they share a unit. Never a
  second y-scale — plot separately or index to a common base instead.
- **A legend is always present for ≥2 series**, so identity is never carried by
  color alone. Pair every chart with a table of exact figures.
- **Values on hover, not on every mark.** Text uses text tokens; the colored swatch
  beside it carries identity.

**Area chart marks** (`/admin/revenue`, hand-drawn SVG, geometry in
[`app/utils/areaChart.ts`](../../frontend/app/utils/areaChart.ts) — no chart library):

- **Lines are 2px, round joins, monotone-smoothed** (Fritsch–Carlson, as d3's
  `curveMonotoneX`): a curve never overshoots a month, so RM 0 stays on the baseline
  and a spike never implies a value the data doesn't have. Never a Catmull-Rom /
  basis spline for money.
- **Fills are a wash, not a block** — the series hue in a vertical gradient from
  26% at the line to 2% at the baseline. The comparison series (booked) is drawn
  first, the headline (collected) on top.
- **Grid is solid hairlines in `--color-border`** (`--color-border-strong` for the
  baseline) with compact ticks in 1 / 2 / 5 steps (`RM 20k`, `RM 40k`) from
  `yTicks()` / `formatCompactMyr()` — ticks label a scale and are the only place an
  amount may abbreviate.
- **Markers wear a 2px ring in the surface colour** (`--color-bg-elevated`) so they
  stay legible where the lines cross: a resting 8px dot on the latest month per
  series, 10px dots on the hovered month.
- **A crosshair snaps to the nearest month** (readers aim at a date, not a 2px line);
  one tooltip lists every series, value first with a short line key. Month labels
  thin out by width (`labelStep`) so ticks never collide.
- **A refetch keeps the frame** — on a range switch the previous chart stays on
  screen at reduced opacity until the new data lands.

### Iridescent gradient stops

Used for premium moments only — hero text, top-of-nav hairline, brand dot. Never for body content.

| Token | Hex | Role |
|---|---|---|
| `--grad-aurora-indigo` | `#6366F1` | |
| `--grad-aurora-blue` | `#0071E3` | |
| `--grad-aurora-cyan` | `#06B6D4` | |
| `--grad-aurora-violet` | `#A855F7` | |
| `--grad-aurora-pink` | `#EC4899` | |

### Composite gradients

| Token | Use |
|---|---|
| `--grad-iridescent` | Brand dot, premium accents (135° violet → blue → cyan) |
| `--grad-aurora-line` | Animated 1px hairline at top of navbar/footer |
| `--grad-text-premium` | Subtle mono gradient on headlines |
| `--grad-text-accent` | Gradient text (used on hero headline highlight) |
| `--grad-cta` | Primary gradient pill button background |

### Nav theme tokens

These flip automatically with `:root` / `.dark`. Use for any sticky overlay surface.

- `--nav-bg-top` — translucent header backdrop when at top of page (legacy; the floating header no longer uses it)
- `--nav-bg-scrolled` — translucent backdrop for secondary overlays (hero eyebrow badge, partner header, login cards, projects filter bar)
- `--nav-bg-solid` — **fully opaque** nav surface (`#FFFFFF` / `#0A0F1F`). The floating site header and hero pill use this so link text never has page content bleeding through behind it
- `--nav-mobile-bg` — mobile menu sheet; aliases `--nav-bg-solid`

**Rule:** never bind these to `colorMode.value` in JS — drive them only through CSS variables to avoid hydration FOUC.

### Component-family tokens

Larger component families get their own prefixed token group in `main.css` (light + `.dark`), documented with the family's pattern section:

- `--kanban-*` — team kanban board surfaces (§12.14)
- `--calendar-*` — team calendar grid + day chips (§12.15)
- `--collab-*` — studio-partner co-branding: the logo plate + each partner's brand colours (§7 "Partner co-branding")
- `--band-ink-*` / `--band-tile-bg` — the story bands: the inverted chapter's text / border / accent palette and the tile that sits on the grey band (§7 "Story bands")

---

## 3. Typography

- **Body family:** Inter (fallback: the system sans, which is SF Pro on Apple via `-apple-system`; there are no named `SF Pro` entries, see [OG-IMAGES.md](./OG-IMAGES.md)). Self-hosted via `@nuxt/fonts` (`fonts.families` in `nuxt.config.ts`, `global: true`, `display: swap`). `global` is required: the OG image renderer only sees fonts declared that way ([OG-IMAGES.md](./OG-IMAGES.md)).
- **Display family:** Outfit (`--font-display`, weights 400/500/600), used on signature headlines via the `.font-display` class — it sets the family only, so weight/tracking come from utilities (e.g. the hero headline is `font-display font-medium tracking-tight`). Falls back to Inter so headings never flash in a system face. Also self-hosted via `@nuxt/fonts`.
- **Feature settings:** `cv11`, `ss01`. Body letter-spacing `-0.011em`.
- **Headings:** weight `600`, letter-spacing `-0.022em`, line-height `1.08`. `h1` tightens to `-0.045em`.

### Scale

| Use | Size | Tracking | Weight |
|---|---|---|---|
| Hero display | `clamp(52px, 9vw, 112px)` | `-0.05em` | 600 |
| Page H1 | `clamp(40px, 6vw, 72px)` | `-0.045em` | 600 |
| Section H2 | `2.25rem`–`3rem` | `-0.022em` | 600 |
| Card title | `20px` | tight | 600 |
| Body | `16–19px` | `-0.011em` | 400 |
| Caption / label | `12–13px` | `0` | 400–500 |
| Stat numeral | `2.5–3rem` | tight | 600, **tabular-nums** |

### Utility classes

- `.text-gradient` — accent gradient on text
- `.text-gradient-mono` — premium graphite gradient
- `.eyebrow` — uppercase, 12px, gradient accent
- `.label` — 12px, secondary color
- `.tabular-nums` — `font-variant-numeric: tabular-nums` for data
- `.font-display` — Outfit display family (weight/tracking via utilities)

---

## 4. Spacing & layout

- **Container:** `max-w-7xl mx-auto px-6` for desktop content rows.
- **Section padding:** `py-32` (128px) standard; `py-20` for compact CTA banners.
- **Spacing rhythm:** 4 / 8 / 12 / 16 / 24 / 32 / 48 / 64 / 96 / 128.
- **Hero min-height:** `calc(100vh - 49px)` (viewport minus nav 48px + 1px aurora hairline).
- **Breakpoints:** Tailwind defaults — `sm` 640, `md` 768, `lg` 1024, `xl` 1280.

---

## 5. Elevation

| Token | Use |
|---|---|
| `--shadow-xs` | 1px subtle border-replacement |
| `--shadow-sm` | Resting cards |
| `--shadow-md` | Raised buttons on hover |
| `--shadow-lg` | Modals, sheets |
| `--shadow-glow` | Focus ring (4px accent) |
| `--shadow-card-hover` | Project card hover (16px elevation) |

Cards use `border + bg-elevated`. On hover, lift `translateY(-4px)` + apply `--shadow-card-hover`.

---

## 6. Buttons

All buttons are 44pt tall (Apple HIG touch target), pill-shaped (`border-radius: 980px`), `font-weight: 500`, `font-size: 14px`. `:active` scales to `0.97`.

| Class | Style |
|---|---|
| `.btn-pill-primary` | Solid `--color-text` on `--color-bg` (high contrast) |
| `.btn-pill-ghost` | Transparent + `--color-border-strong` |
| `.btn-pill-accent` | `--grad-cta` gradient + brand-tinted shadow + hover lift |
| `.btn-pill-success` | Solid `--color-success` (green) + white text — WhatsApp / positive actions |
| `.btn-pill-warning` | Solid `--color-warning` (orange) + dark label — convert / upgrade actions (e.g. "Expand to detailed") |
| `.btn-pill-preview` | Soft `--color-warning-soft` fill + orange label — the live in-app "Preview" action (`AdminDocumentPreviewModal`), so it reads distinct from the neutral ghost "View PDF" beside it |
| `.btn-pill-danger` | Solid `--color-danger` (red) + white label — destructive actions (e.g. "Revert changes") |
| `.btn-pill-silver` | `--color-silver` metallic fill — neutral secondary actions (e.g. "Move back to draft") |

**Rule:** one primary CTA per screen. Secondary actions are ghost or silver; WhatsApp/positive actions use success green.

**Form-control height parity.** Inputs, selects, and buttons share a **44px** control height so they line up on the same row — buttons via `.btn-pill` (44px), text fields via `.contact-input` (44px). Never pair a `.btn-pill` with an ad-hoc short input (they misalign, as the referral "Tie" control did): use `.contact-input`, or set the field to `height: 44px`. When an input + button don't fit comfortably side by side, stack them full-width instead of shrinking either below 44px.

**Controls sharing a flex row share a height — no fixed heights on row members.** A control that sits beside another in one line must not hard-code its own height (`h-[38px]`, inline `height: 34px`): give it `self-stretch` (+ a `min-h-*` fallback for standalone use) so the row's tallest member sets the height for all. This is how `AdminRateToggle` pairs with `.contact-input` and how the `AdminDocumentPreviewModal` trigger matches the submit button beside it.

**Number inputs have no spinner.** The browser's up/down spin arrows are stripped globally in `main.css` — they never fit this UI. Use `type="number"` + `inputmode="numeric"` for a clean field with a numeric keypad on mobile.

### 6.1 Glass nav & chip surfaces

Two pill-family surfaces for floating overlays (introduced by the hero `HeroEpoch`). Both are theme-driven so they read in light **and** dark — never bind their backgrounds to `colorMode` in JS.

| Class | Style |
|---|---|
| `.glass-nav` | Floating nav pill rail — **opaque** `--nav-bg-solid` + `--color-border` hairline + `--shadow-lg`, fully rounded, no backdrop blur. Shared by the site header and the hero's morphing pill (the dock handoff depends on them matching). It was frosted/translucent until Oct 2026; that was dropped because content scrolling underneath made the nav links hard to read. |
| `.pill-chip` | Shared chip surface — `--color-bg-elevated` + `--color-border` + `--shadow-sm`, fully rounded; hover → `--color-border-strong`. **One rule**, reused identically by the hero nav "Get in touch" pill and every marquee logo card. Size/padding via utilities at the call site. |

---

## 7. Components

Components organize by **scope**, not by atomic level.

### Folder structure

- `components/shared/` — used in 2+ portals (e.g. `BrandMark`, `ProjectCard`, `SectionHeader`)
- `components/shared/primitives/` — domain primitives (`PriceTag`, `StatusPill`, `ReferenceCode`, `DateRange`)
- `components/public/` — public landing site only
- `components/admin/` — admin portal only
- `components/portal/` — client portal only

### Rules

- We don't wrap `@nuxt/ui` components as atoms — the library is our primitive layer
- Genuine domain primitives (MYR formatting, status colors, reference codes) live in `shared/primitives/`
- Extract a shared component when used in 3+ places (rule of three)
- A component used in only 1 portal stays in that portal's folder, even if it could theoretically be reused

### Why not atomic design (atoms/molecules/organisms)?

`@nuxt/ui v4` already provides our atom layer. Tailwind v4 + CSS vars in `main.css` provide our styling primitives. Adding folder hierarchy for atomic levels would duplicate what the libraries already give us, while creating categorization overhead. We organize by **where a component is used** because that's the question we actually ask when adding new files. If this product ever splits into a sister product that should share components, extract into a real package (`@axelnova/ui`) at that point.

### Layouts

Three layouts, one per scope:

- `layouts/public.vue` — marketing site (header + footer + iridescent hairline)
- `layouts/admin.vue` — admin shell (topbar + collapsible sidebar; nav populated in Phase 3)
- `layouts/portal.vue` — client portal (calmer header, max-w-5xl content, minimal footer)

There is **no `default.vue`**. Every page must declare `definePageMeta({ layout: 'public' | 'admin' | 'portal' })` (or `layout: false` for fully standalone surfaces like `/admin/login` and `/proposals/[slug]`).

### Page folders mirror layout scopes

```
pages/
├── public/    → URLs DO NOT include "/public" (stripped by pages:extend hook)
├── admin/     → /admin/*
└── portal/    → /portal/*
```

`pages/public/about.vue` → `/about`. `pages/public/legal/terms.vue` → `/legal/terms`. The stripping is handled by a `pages:extend` hook in `nuxt.config.ts` (function `stripPublicPrefix`). Do not delete or rename it without auditing every public URL.

When Nuxt fixes the `(group)` route-group syntax in a future release, this hook can be removed in favor of `pages/(public)/...`. Probe it on each Nuxt upgrade with a test page; until then, the hook stays.

### `BrandMark`
- Variants: `default` (icon + wordmark), `compact` (smaller, used in admin topbar), `mark-only` (icon only), `stacked` (oversized mark **above** the wordmark — the branding-moment pose, used by `HeroLoader`; 64 / 80 / **120px** at base / `sm` / `md`, wordmark 17 / 19 / 28px)
- Wraps the canonical `.brand-logo-glow` drop-shadow — never reimplement the gradient/glow inline
- Used in `public.vue` header AND footer, `admin.vue` topbar, `portal.vue` header

### `VideoBackground`
- Full-bleed ambient mp4 layer behind page content — fixed, click-through, `z-index:-1`, `object-fit: cover`.
- Solid `--color-bg` always paints underneath, so a failed load degrades to the app background.
- Forces `muted` on mount (hydration can drop the prop and break autoplay); paused on first frame under `prefers-reduced-motion`.
- Used by the admin / team / partner login screens, each passing its own `src` footage behind the liquid-glass sign-in card.

### `SectionHeader`
- `eyebrow` (uppercase gradient)
- `title` (h2; `as="h1"` when it is the page's main heading — one per page, see [SEO.md](./SEO.md))
- `subtitle` (optional)
- `subtitleHtml` (optional) — server-sanitised HTML used instead of `subtitle`, rendered in a `<div class="rich-intro">` (block markup can't sit inside the `<p>`). Today: a service description on the `/services/{slug}` hero when the page has no hand-written `heroSubtitle`.
- `action` (link with chevron, gap grows on hover)
- `wide` (optional) — the title runs the full container width instead of `max-w-2xl`; the subtitle keeps a `max-w-3xl` measure. Used by the `/services` and `/about` page titles.

### `ProjectCard`
- 24px padding, 16px radius, `bg-elevated` + hairline border.
- 40×40 accent-tinted icon tile (top-left).
- Status pill with colored dot (Live / Soon / In progress).
- Hover: `translateY(-4px)` + `card-glow` radial wash + arrow CTA fades in.

### `FeaturedProjectCard`
The landing "Featured projects" card (`components/shared/`, rendered by `FeaturedProjectsCarousel`). A fake browser window — traffic-light chrome + host address bar — over an `aspect-3/2` preview, then name, like button, status pill, description, and stack tags.

Preview source, in priority order:
1. **`project.coverImage`** (API `cover_image_url`) — a self-hosted capture at `/previews/<slug>.webp`, captured at 1280×800 @2x. Renders during SSR, so the card is filled on first paint. **This is the intended path** — set it for every featured project.
2. **mShots** (`s.wp.com/mshots/v1/…`) — keyless live screenshots, fallback only. It generates asynchronously and the first hit returns a placeholder, so the card shimmers through 4 retries and can stay blank for seconds or forever. Never rely on it for a project that is actually featured.
3. Gradient tile, when there is no URL either.

A cover that 404s falls through to step 2 rather than leaving a broken image in the frame.

### `ServicePackageCard`
The one package card for `/services` (brief: first 5 features + "+N more features →") and `/services/{slug}` (full, anchored by package slug) — see [PUBLIC-COMPONENTS.md](./PUBLIC-COMPONENTS.md#servicepackagecard). 32px padding, 16px radius, `bg-secondary` + hairline; `featured` = 2px `--color-accent` border + "Most popular" pill. **A card that renders at different widths sizes its type with a container query** (`@container` on the card, `@sm:` on the price), not viewport breakpoints — the same card is 3-up in the listing's `max-w-7xl` and the service page's `max-w-5xl`.

### Domain primitives

- **`PriceTag`** — the one format for catalog prices and estimate ranges (services index + detail cards, the /services estimator, the admin quote builder's guide estimate): `RM 2,500 – 4,000` (currency once, en dash, no decimals on whole ringgit), `From RM 20,000` when there is no max (never "From" with a range), one figure when min = max; cents only when an end has them, then on both. Props: `min`, `max?` (null = open-ended), `unit?` (the package's unit from data, rendered small and muted after the price), `symbol?` (default `RM`; amounts arrive pre-converted for the services currency switcher), `stacked?` (unit on its own line). The amount inherits the parent's font size. Formatting lives in `utils/priceTag.ts` (unit-tested). Document money — invoices, line items, totals — keeps the house 2-decimal `formatMyr` (`utils/money.ts`).
- **`StatusPill`** — status badge with semantic tone mapping. Props: `status`, `type` (`lead` | `quotation` | `project` | `invoice` | `milestone` | `referral` | `referral_partner` | `task` | `user` | `feedback`). Reads existing CSS tokens (`--color-accent`, `--color-success`, `--color-warning`, `--color-danger`); no new color tokens introduced. `referral` / `referral_partner` were added for the `/admin/referrals` hub (Task 2 of the portal restructure) — first real adoption of this primitive; earlier admin pages still use the older `AdminStatusPill.vue` (data-attribute driven, `main.css` tokens) and haven't been migrated. `task` (Task 5 — the tasks engine) maps the workflow spine: `open` neutral, `in_progress` info, `completed`/`paid` success, `payment_pending` warn. `user` (Task 8 — `/admin/users`) is derived client-side from `deactivated_at`, not a stored enum: `active` success, `deactivated` danger. Role itself (founder/marketer/engineer) is a separate chip built from `data/workspaceRoles.ts`, not this primitive — founder gets a distinct warning/gold tone + crown icon. `feedback` (the Feedback & Reviews module — see [FEEDBACK-MODULE.md](../global/FEEDBACK-MODULE.md)) maps the review lifecycle: `pending` warn, `approved` info (accent), `published` success, `archived` neutral/muted; the option list lives in `data/feedbackStatuses.ts` alongside the NPS-bucket chip tones.
- **`TaskPayBadge`** — the task payment badge (Task 5, §12.14). Props: `state` (`none` | `pending` | `paid`), `amount` (RM, nullable). Renders **nothing** for `none` — payment is a card badge, never a kanban column, because most tasks carry no extra pay. `pending` reads warning, `paid` reads success; amount formatting matches `PriceTag` (Intl `ms-MY`, no cents). Shared by the admin tasks table, the team kanban card, and the calendar's completed log.
- **`ReferenceCode`** — monospace document-code display (e.g. `AXNQ-2026-0012`) with click-to-copy via `useClipboard`. Renders any string; falls back to plain span when `copyable={false}`.
- **`DateRange`** — Intl `en-MY` formatted dates. Formats: `short`, `long`, `relative`. Accepts optional `prefix` ("Valid until", "Issued").
- **`FeedbackScale`** (`components/shared/FeedbackScale.vue`) — the dot/pill rating scale shared by the public `/feedback/{token}` form and the admin review pages. Props: `modelValue`, `max` (5 ratings / 10 NPS), `min` (NPS passes 0), `readonly`, optional `labels` end-captions. Selected pill fills `--color-accent`, the run-up below fills `--color-accent-soft`; clicking the selected pill clears an optional score. No native inputs.

### Partner co-branding

Pages and cards for a studio partner (see [COLLABORATIONS.md](../global/COLLABORATIONS.md)) carry the partner's brand **through tokens only**:

- **Scope class.** Wrap the partner's page, card or chip in `.collab-{slug}` (today: `.collab-trlabs` and `.collab-rekaware`, defined last in `main.css`). It re-points `--color-accent`, `--color-accent-hover`, `--color-accent-soft`, `--grad-text-accent`, `--grad-cta` and `--shadow-glow` at the partner's `--collab-{slug}-*` tokens, so eyebrows, `.text-gradient`, `SectionHeader` rules, selected pills, focus glows and `.btn-pill-accent` all take the co-brand. Components never name a partner colour.
- **The co-brand gradient** runs Axel Nova blue → violet → the partner's colour (`--grad-collab-trlabs`, `--grad-collab-rekaware`), so shared elements read as both studios.
- **Dark mode picks the partner colour that passes contrast.** The TRLabs rust (`#832B00`) is the light-mode accent; on navy it fails contrast, so `.dark` swaps the accent to their orange (`#FF6B35`). The RekaWARE navy (`#09112F`) leads in light mode; their blue (`#024FFE`) is only 3.2:1 on navy, so `.dark` uses a lighter tint of it (`#4D84FF`, 5.5:1), with its own `--collab-rekaware-hover`. Both of their colours are blue, so its hero glow (Axel Nova blue meeting RekaWARE blue) is subtler than TRLabs'.
- **Logo plates.** Every partner mark, and the Axel Nova mark it is paired with, sits on `.collab-logo-plate`: `--collab-logo-plate` is white in light mode and `#F5F5F7` in dark mode, with a hairline border and `--shadow-sm`. A dark-ink logo therefore stays legible in both themes without a second logo file.
- **A new partner** gets its own `--collab-{slug}-*` tokens (light + `.dark`) and its own `.collab-{slug}` scope block. An unknown slug simply falls back to the house accent.

### Story bands

Long-form "about" pages (`/company`) tell their story in chapters that alternate between the page surface and solid full-bleed bands. Two band classes in `main.css`, both setting **only colour and custom properties, never `position`** (hard rule 8 — a Tailwind `relative` / `overflow-hidden` on the same section keeps working; decorative glows are their own absolutely positioned children):

- **`.band-soft`** — the grey chapter: `--color-bg-secondary` with a hairline top and bottom. A box resting on it uses **`.band-tile`** (`--band-tile-bg` + hairline): white on the grey band in light mode, the elevated tone in dark mode, where the band is already the lighter surface.
- **`.band-ink`** — the one inverted chapter per page. It re-points `--color-bg`, `--color-bg-elevated`, the three text tokens, both border tokens, `--color-accent(-hover/-soft)`, `--grad-text-accent` and `--shadow-glow` at the `--band-ink-*` palette, so `SectionHeader`, `.eyebrow`, hairlines, pills and focus rings inside it read on navy without naming a colour (the same mechanism as the partner scope above). Light mode paints it `#0A0F1F` (the brand navy); dark mode sinks it to `#060A16`, below the page, so it still reads as the deeper chapter.
- **Rhythm.** Page surface between bands, generous `py-32` inside them, and one ink band per page — it is the chapter's emphasis, not a wallpaper. Each band carries its own `max-w-7xl mx-auto px-6` container; the page root is full-width.
- Both bands take `class="reveal"` like any section.

### `.icon-gradient`
Fills an icon glyph with `--grad-text-accent`, so an icon paired with `.text-gradient` text reads as one lockup (the hero pill's "Axel Nova" chevron). Do **not** reach for `.text-gradient` on an icon — it clips a gradient to *text*, and an icon has none, so it renders as nothing. `UIcon` draws the glyph as a mask over `background-color: currentColor`, which is why replacing the background paints the glyph itself.

### Blog prose (`.blog-prose`, `.blog-toc`)
Article bodies arrive as backend-sanitised HTML (see [BLOG.md](../global/BLOG.md)) and are styled by element in `main.css` under `.blog-prose` — 17px / 1.75 body in `--color-text-secondary`, `strong` and headings in `--color-text`, links in `--color-accent`, blockquote with an accent left rule, `code` on `--color-bg-secondary`, `pre` on `--color-bg-sunken`, rounded images. The body starts at `h3` (the layout owns `h2` section headings, which carry `.blog-section-anchor` for a 6rem scroll margin under the fixed header). `.blog-toc` links go secondary → text on hover / `.is-active`. Reading width is `max-w-[68ch]`. The article introduction uses `.blog-intro` (19px / 1.6 in `--color-text-secondary`, `strong` lifted to `--color-text` at 600, `em` italic, `p + p` 0.75em apart) — inline emphasis only, no underline (reads as a link). The admin Tiptap surface is `.blog-editor`; add `.is-compact` for short fields like the introduction (and a service description). A **service description** (`CatalogMarkdown::descriptionHtml` — bold, italic, paragraphs, bullet / numbered lists) renders in `.rich-intro`: `strong` lifted to `--color-text` at 600, `em` italic, blocks 0.75em apart, list styles restored (disc / decimal, `--color-text-tertiary` markers). On `/services` it runs the **full content width** above the packages (no `max-w`); the caller sets size and colour. The post format (Guide / Article / …) before the date renders as `.blog-format-pill` — an uppercase accent label on `--color-accent-soft`, fully rounded; the caller sets the font size (10px on `BlogCard`, 11px in the `BlogArticle` header). Tokens only; verified light + dark.

### Filter pills
- 28px tall, 16px horizontal padding, hairline border.
- Active: solid `--color-text`, `--shadow-sm`.

---

## 8. Motion

**Single source of truth: [MOTION.md](MOTION.md)** — tokens (`app/utils/motion.ts`),
composables, Lenis smooth-scroll plumbing, and the rules for adding animations.
Highlights:

- **Tokens, never magic numbers:** durations 0.3/0.6/0.9/1.2s, default ease `power3.out`, staggers 0.08/0.1/0.14, reveals y: 52 from `top 85%`.
- **Dashboard register is faster:** 0.3–0.5s; no parallax/magnetic/SplitText on admin/portal.
- **Aurora drift:** 24s `ease-in-out` infinite alternate (background mesh, `.bg-aurora` — a top-anchored band for page sections).
- **Loader grid:** `.loader-grid` — the homepage loading screen's backdrop. 64px cells drawn from `--color-border` panning one full cell per 6s (linear, so the loop is seamless), radially masked so it fades toward the edges, over a 4.5s `--color-accent-soft` bloom. It is **its own absolutely-positioned child element**, not a `::before` on a wrapper — see hard rule 8.
- **Aurora line shift:** 14s ease-in-out infinite (navbar gradient hairline).
- **Collab glow meet:** 9s `ease-in-out` infinite alternate (`/collaborations/trlabs` hero). Two full-screen-width co-brand glows (Axel Nova blue from the left, the partner colour from the right) drift `6vw` toward the middle and scale to 1.1 while fading from 0.7 to 1 opacity, then ease back. Transform and opacity only, blur on each glow (not the wrapper), still under reduced motion.
- **Company hero box:** the `/company` hero entrance — the `/collaborations/trlabs` card choreography on one box (`CompanyHeroCard`): the mark arrives from the left inside a small box, which then expands into its named card (clip-path) while the title beside it rises. Pre-paint hold on `data-company-intro`. Behind it the **brand glow meet**: blue from the left, violet from the right, same 9s drift as the collab glow. Details in [MOTION.md](MOTION.md).
- **Page transition:** GSAP JS hooks on `<NuxtPage>` (`out-in`): leave 0.3s, enter 0.45s.
- **Reduced motion:** entrances are no-ops (content instantly visible), Lenis disabled; essential state transitions kept.

### Scroll reveal contract

- Add `class="reveal"` to elements that should fade in.
- Page must call `useScrollReveal('.reveal')` once.
- The composable handles `prefers-reduced-motion`, ScrollTrigger refresh, and unmount cleanup.
- The section holding the URL's `#hash` target is never hidden — a visitor arriving by a hash link sees it at once ([MOTION.md](./MOTION.md#plumbing)).
- **Do not add `opacity-0` Tailwind classes** — let GSAP set the initial state, so content stays visible if JS fails.

---

## 9. Accessibility

- Body text contrast ≥ 4.5:1 in both modes (verified with WebAIM contrast checker).
- All interactive elements have a visible focus ring via `--shadow-glow`.
- Touch targets ≥ 44×44pt.
- Icons-only buttons must have `aria-label`.
- Animations respect `prefers-reduced-motion: reduce`.
- Heading hierarchy is sequential — no skipped levels.
- Semantic HTML: `<nav>`, `<main>`, `<footer>`, `<section>`.

---

## 10. Hard rules (do not break)

1. **No `colorMode.value` in template `:style` for layout surfaces.** Use CSS vars; `.dark` is set pre-paint by `@nuxt/ui`.
2. **No hardcoded hex in `.vue` files.** Add a token to `main.css` first.
3. **No emojis as icons.** Use `<UIcon>` (Lucide via Iconify).
4. **No `opacity-0` static class on JS-revealed elements.** Use `gsap.set()` in `onMounted`.
5. **One primary CTA per screen.**
6. **Tailwind v4 canonical classes** — `tracking-tighter`, not `tracking-[-0.05em]`; `border-b-0!`, not `!border-b-0`.
7. **Iridescent gradients are sparse.** Hero headline accent, brand dot, top-of-nav hairline, CTA banner backdrop. That's it.
8. **Never put a `main.css` positioning utility on a Tailwind-positioned element.** `main.css` is unlayered, so its `position:` beats Tailwind's layered `fixed` / `absolute` on the same element. A decorative wrapper class that sets `position: relative` will silently drop a `fixed` overlay into normal flow, where it shrinks to its content and exposes the page behind it. Make the decoration its own absolutely-positioned **child** instead. (Same trap as the `h1 {}` base rule beating layered typography utilities.)
9. **Full-screen intro overlays render during SSR.** A `v-if` flipped in `onMounted` paints the page first and then slams the overlay over it — the same class of bug as rule 1. Ship the overlay in the server HTML, and hide the cases that must not see it with a pre-paint inline script + an attribute selector (`html[data-intro-seen] .hero-loader`), never with a `colorMode`- or hydration-dependent binding. Always pair it with a `<noscript>` rule that hides the overlay, so a JS failure can't leave the page permanently covered.
10. **One money format: `RM 2,700.00`.** Every amount or price — admin, team, partner portal, public site, PDFs, emails — is "RM", a space, comma thousands and **always two decimals** (`RM 0.00`, `RM 970.50`). Use `formatMyr()` / `formatAmount()` from [`app/utils/money.ts`](../../frontend/app/utils/money.ts); never a local `toLocaleString` or `maximumFractionDigits: 0`. Only compact chart-axis ticks (`RM 12k`) may abbreviate — they label a scale, not an amount.

---

## 11. Adding a new page — checklist

- [ ] Declare `definePageMeta({ layout: 'public' | 'admin' | 'portal' })` (or `layout: false` for standalone surfaces).
- [ ] Top section either centered hero or full-bleed with section padding `py-32` (public only).
- [ ] Call `useScrollReveal('.reveal')` once in `<script setup>` (public only — admin/portal don't use scroll reveal).
- [ ] All surfaces use `var(--color-bg-*)` / borders use `var(--color-border)`.
- [ ] Buttons use `.btn-pill-*` classes.
- [ ] Verified light + dark, mobile (375px) + desktop (1440px).
- [ ] No `opacity-0` on JS-animated elements.

---

## 12. Admin form patterns

These patterns are the source of truth for admin CMS forms (`/admin/services/categories/[id]`, `/admin/services/packages/[id]`, future admin entities). New admin forms must reuse them, not invent variants.

### 12.1 Page header — no eyebrow

Admin pages use a single `<h1>` for the page title. No "Admin · CMS" eyebrow above it.

**Why:** the sidebar + route already tell the user they're in admin. The eyebrow was redundant chrome that fought the page title for attention.

```vue
<div class="mb-6">
  <h1 class="text-[28px] font-bold tracking-tight" :style="{ color: 'var(--color-text)' }">
    {{ isNew ? 'New package' : 'Edit package' }}
  </h1>
</div>
```

Pages this applies to (audit before adding a new admin form): `services/index`, `services/categories/[id]`, `services/packages/[id]`, `projects/index`, `projects/[id]`. Any new admin index/edit page should match.

### 12.2 Toggle row-card

The canonical admin toggle. Full-width clickable card; the **whole row** is the click target, not just the switch.

**Anatomy** (left → right):
1. **Icon tile** — `size-9` rounded-lg square. Tinted with the on-color when active, neutral (`bg-elevated` + `text-tertiary`) when off.
2. **Label + subtitle** — title (`13px font-medium`) over a `11px text-tertiary` subtitle that explains what toggling does.
3. **Sliding switch** — track `2.25rem × 1.25rem`, knob `size-4` (white, `bg-white shadow`), slides from `left: 0.125rem` (off) to `left: 1.125rem` (on).

**State semantics:**
- **Off:** `border: var(--color-border)`, `background: var(--color-bg)`, label uses `text-tertiary`. Switch track is grey (see token gap below) — clearly inactive but **never** opacity-dimmed. The switch must look like a real, clickable control in both states.
- **On:** `border: <on-color>`, `background: var(--color-bg-elevated)`, label uses `text` (full). Switch track fills with the on-color. Knob stays white.

**Color semantics for the on-state:**

| Concept | On-color | Soft tile bg | Used for |
|---|---|---|---|
| Brand / "this is the chosen one" | `--color-accent` | `--color-accent-soft` | Featured, Default tab, primary on/off settings |
| Published / "visible to public" | `--color-success` | `--color-success-soft` | Active toggles |

> ✅ **Resolved.** `--color-success-soft` is now defined in `main.css` (light `rgba(48, 209, 88, 0.12)`, dark `rgba(48, 209, 88, 0.18)`). All admin forms migrated to `var(--color-success)` / `var(--color-success-soft)` — no more `#10b981` or `rgba(16, 185, 129, …)` in components.

> ✅ **Resolved.** `--color-switch-off-track` is now defined in `main.css` (light `#d1d5db`, dark `rgba(255,255,255,0.18)`) — new toggles (feedback module onward) consume it; older forms still carry the literal and can migrate opportunistically.

> ✅ **Resolved.** `--color-on-accent: #FFFFFF` and `--color-on-success: #FFFFFF` are now defined in `main.css` for foregrounds on filled accent/success surfaces. Existing `var(--color-on-accent, #fff)` fallbacks now resolve to the token.

**Subtitle copy — be specific.** "Visible on the public services page" beats "Active". The subtitle is what disambiguates two toggles that look visually similar.

**One toggle per concern.** Don't bundle (e.g. don't make a single switch toggle both "active" and "featured"). A row-card per concern.

**Layout.** Stack vertically with `space-y-2` inside the card. Toggle group always sits below structured fields (slug, prices, etc.) and above form actions (Save / Cancel).

### 12.3 Sort-order pill picker

Replaces raw `<input type="number">` for `sort_order` columns on entities that live in an ordered list (categories, packages, projects).

**Anatomy** (full-width row, `flex items-center gap-1.5 flex-wrap`):

1. **Left chevron** — `i-lucide-chevron-left`, `size-9` button. Disabled at `sort_order <= 0` (`opacity-30`).
2. **Numbered pills** — one per occupied position in the current scope. `size-9` rounded-lg. Selected fills with `--color-accent` + white knob; unselected uses `bg-elevated` + `text`.
3. **Append pill** — dashed-border `i-lucide-plus` button representing the next available slot. Selected when `form.sort_order === nextAvailableSort`. Default for new records.
4. **Right chevron** — mirror of left, disabled at `sort_order >= nextAvailableSort`.

**Helper text** sits below: `+ auto-appends at position {{ nextAvailableSort }}. Click an existing number to insert there — the colliding row shifts down.`

**Behaviour contract:**
- For **new** records: default `form.sort_order = nextAvailableSort` once siblings have loaded (i.e. `[+]` highlighted).
- For **edit** records: `form.sort_order` reflects the current position; the matching pill is highlighted.
- Clicking a pill or chevron only updates `form.sort_order`. The actual reorder/shift happens **server-side** in `App\Support\SortOrder` (`placeNew` for create, `move` for update) — never duplicate the math client-side.
- The pill list is derived from `siblings` fetched via the entity's index endpoint (e.g. `GET /api/v1/admin/service-packages?service_category_id=N`). Refetch when the scope changes.

**Where it applies.** Every admin entity with a `sort_order` column. Future entities (orders, FAQ items, testimonials, etc.) get this same picker — never a number input.

### 12.4 Pastel section header (admin lists)

For grouped lists (e.g. service categories on `/admin/services` each containing packages), the **group header strip** uses the brand pastel so each card is visually bounded against the page background.

```vue
<header class="flex items-center gap-3 px-5 py-4 border-b"
  :style="{ borderColor: 'var(--color-border)', background: 'var(--color-accent-soft)' }">
  <!-- icon container (rgba white panel + accent icon) -->
  <!-- title + description in default text colors (readable on pastel) -->
  <!-- action buttons: white-tinted rgba background, neutral border, default text -->
</header>
```

**Rules:**
- Header background: `--color-accent-soft` (the existing token, do not invent a new pastel).
- Title text: `--color-text`. Description: `--color-text-secondary`. Both stay legible on the pastel without inversion.
- Header actions are **Active switch · Edit icon** (§12.18), both borderless on the pastel. Adding a child is **not** a header action — it is the list's closing **+ New package** row (§12.18). **No Delete on the listing**: it lives at the foot of the record's edit page (see §12.18).
- The list of children below the header sits on the standard `--color-bg`, so each group reads as a card with a tinted cap.

**Do not** use full `--color-accent` (saturated brand) for these strips — that competes with primary CTAs and reads as too aggressive for content-grouping. Reserve solid accent for one primary CTA per screen (Section 6).

### 12.5 Cross-form consistency checklist

When adding a new admin form, verify:

- [ ] No "Admin · CMS" eyebrow (12.1).
- [ ] All boolean fields render as toggle row-cards (12.2), not native checkboxes.
- [ ] Any `sort_order` field renders as the pill picker (12.3), not a number input.
- [ ] Short fixed-list dropdowns (statuses, units, modes) render as a pill button group (12.6), not a native `<select>`.
- [ ] Variable / longer-list dropdowns render as the popover dropdown (12.7), not a native `<select>`.
- [ ] Icon-name fields use the curated icon picker (12.8), never a free-text Iconify input.
- [ ] Subtitle copy on every toggle is specific to the user-visible effect.
- [ ] On-colors match the semantic table (12.2): accent for "selected/featured/default", success for "published/visible".
- [ ] Knob in the switch is always white; only the track changes color.
- [ ] No hardcoded hex — use tokens (and add new tokens to `main.css` if missing).
- [ ] Click target is the whole card / pill, not just the switch / number.

### 12.6 Pill button group (short fixed lists)

Replaces `<select>` for finite enumerations: ETA units, statuses, units of measure, mode toggles. Uses the `.standard-pill` global class (in `main.css` alongside `.status-pill`).

**When to use:** option count is fixed and ≤ 8 (otherwise the row wraps awkwardly — switch to 12.7 popover dropdown).

**Anatomy:** `flex flex-wrap gap-1.5` of `.standard-pill` buttons. Each pill is rounded-full (9999px), `12px` font, `0.375rem 0.75rem` padding, single-line, hover gets `--color-border-strong`.

**Selected styling depends on the option's semantic colour:**
- Generic / no semantic tone → `borderColor: var(--color-accent)`, `background: var(--color-accent-soft)`, `color: var(--color-accent)`.
- Per-option semantic tone (e.g. project status: live → success, wip → warning, planning → accent) → use the option's `color` + `bg` from a shared status-options data file. See [data/projectStatuses.ts](frontend/app/data/projectStatuses.ts).

**Sources of truth for option lists.** Don't inline option arrays in the component. Put them in `data/<thing>Statuses.ts` so the same list powers both the form picker and any read-only badge elsewhere (ProjectCard, etc).

**Where it applies today:**
- `eta_unit` in [packages/[id].vue](frontend/app/pages/admin/services/packages/[id].vue) (4 options, generic accent tone)
- `form.status` in [projects/[id].vue](frontend/app/pages/admin/projects/[id].vue) (4 options, per-status semantic tones)
- `form.availability` in [team/profile.vue](frontend/app/pages/team/profile.vue) (2 options — Available/Busy, per-status semantic tones from [data/availabilityStatuses.ts](frontend/app/data/availabilityStatuses.ts); the same list drives the read-only dot/pill in [layouts/team.vue](frontend/app/layouts/team.vue))
- `form.priority` in [admin/tasks/index.vue](frontend/app/pages/admin/tasks/index.vue) (3 options, per-priority semantic tones from [data/tasks.ts](frontend/app/data/tasks.ts))
- `form.audience` in [admin/announcements/index.vue](frontend/app/pages/admin/announcements/index.vue) (3 options — Team/Partners/Everyone, per-audience semantic tones from [data/announcements.ts](frontend/app/data/announcements.ts); the same list drives the read-only audience pill in the list view)

### 12.7 Popover dropdown (variable / longer lists)

The standard "looks like an input, opens a panel" dropdown. Uses three global classes in `main.css`:

| Class | Role |
|---|---|
| `.standard-select-trigger` | The input-shaped button. Same `border-radius: 12px` and padding as `.contact-input`. On open (`aria-expanded="true"`) gains `--color-accent` border + `--shadow-glow`. |
| `.standard-select-panel` | Absolute-positioned panel, `top: calc(100% + 6px)`, `z-index: 50`, `max-height: 280px` with overflow-y, rounded-xl, `--shadow-lg`. |
| `.standard-select-option` | Row inside the panel — `0.5rem 0.625rem` padding, hover bg `--color-bg-secondary`, selected gets `--color-accent-soft` bg + accent text. |

**Required behaviours:**
- Trigger displays current selection (icon + label + chevron). Chevron rotates 180° when open.
- Click outside closes — implement with a `<div class="fixed inset-0 z-40" @click="open = false" />` invisible backdrop. Z-order: backdrop 40, panel 50.
- **Escape closes** — wire `onKeyStroke('Escape', …)` from `@vueuse/core` (already auto-imported via `@vueuse/nuxt`).
- Selected option shows `i-lucide-check` on the right.
- Panel slides in via the global `dropdown-panel` Vue Transition (defined in `main.css`): `opacity 0.15s + translateY(-4px → 0)`.

**When to use:** option count is variable, can grow with admin actions, or > 8.

**Where it applies today:** `service_category_id` in [packages/[id].vue](frontend/app/pages/admin/services/packages/[id].vue).

### 12.8 Curated icon picker

Free-typing Iconify names is forbidden — every icon-name field is a visual grid picker backed by a curated allowlist. This is what keeps the public surfaces (services page, project cards) visually consistent.

**Source of truth:** the allowlist lives in `data/<scope>Icons.ts`. Today: [data/serviceIcons.ts](frontend/app/data/serviceIcons.ts) (~26 icons grouped by Web / Engineering / Design / Product / Growth / Support).

**Anatomy:** `grid grid-cols-6 sm:grid-cols-9 gap-1.5` of square buttons (`aspect-square rounded-lg border`). Each icon button has:
- `:title` and `:aria-label` set to the human label (e.g. "SaaS / product launch"), so hover and screen reader both work.
- Selected: `--color-accent` border + `--color-accent-soft` background + accent-coloured icon.
- Unselected: `--color-border` + neutral.

**Below the grid:** a one-line caption echoing the current selection — `Selected: <code>i-lucide-globe</code> — Web presence` — so admins know the actual stored value.

Adding a new icon is a one-line addition to the allowlist. Do not let admins type names.

### 12.9 Admin shell

The `admin.vue` layout is the only place these patterns live; no need to duplicate them per page.

**Sticky desktop sidebar.**
- The `≥ md` sidebar is `position: sticky; top: 3.5rem` (clears the `h-14` sticky topbar) with `height: calc(100vh - 3.5rem)` and `self-start` (align-self: flex-start). Without `self-start` the flex child stretches to the full content height and has no room to stick — keep it.
- The inner `<nav>` keeps `overflow-y-auto` as a safety net for very short windows (the one-module-open accordion below normally keeps it inside the viewport). Only the main content column scrolls with the page.

**Sidebar nav items.** Use the global `.admin-nav-item` class (in `main.css`), not per-item inline `:style`. The selected state is driven by `:data-active="isAdminNavActive(item, route.path)"` — an attribute, not an inline background — so hover (`--color-bg-secondary`) still works on inactive items (an inline `background` would always beat a `:hover` class). Items are 44px tall, `14px` text, `size-4.5` icon, `12px` radius; active gets `--color-accent-soft` bg + accent text + `600` weight.

**Sidebar modules — one open at a time (Dec 2026; replaces the multi-open groups, pins and "View more" launchpad).** `adminNav` is `NavGroup[]` (`data/adminNav.ts`) — nine groups (Overview · Sales · Billing · Growth · Partners · Catalog · Workspace · Logs · Pages — the last holds the new-tab links to the other surfaces), each with its own `icon`. Render via `visibleAdminNav(role)` (two-level role filter, group + item; permissive until Phase 0 wires a role). The expanded rail renders `<AdminNavModules v-model:open="openGroup">`: each group is a `.admin-nav-module` row (40px, `14px`/500, `size-4.5` icon, `12px` radius, chevron turning `-90deg → 0` on open) that only opens / folds its panel — never navigates. A single `openGroup` label means opening one module folds the rest; it is derived from the route (the module holding the current page, re-applied on every navigation), not a cookie, so SSR and hydration agree. Pages are `.admin-nav-subitem` rows (36px, `13.5px`, no icon) inside `.admin-nav-panel-list`, whose 1px `--color-border` left guide line runs down the centre of the module icon (`margin-left: 23px`). One accent only — the active page (accent-soft fill + accent text + 600). Its module gets `--color-text` + 600 and an accent icon, and takes the accent-soft fill **only while folded**, standing in for its hidden page. The panel animates with `grid-template-rows: 0fr → 1fr` (0.24s, padding lives on the inner list so the clip can fold to 0); folded panels are `inert`; reduced motion turns both transitions off. The collapsed desktop rail shows one `.admin-nav-item` icon per module (accent-filled when it holds the current page) that opens a `.admin-nav-flyout` UPopover to its right — module name in the `11px` uppercase tertiary eyebrow, then the pages with their icons (`.admin-nav-flyout-item`, 36px, `8px` radius). Elevated tokened surface like the tooltip, because it's teleported too.

**Collapsed-rail tooltips.** Every icon in the collapsed rail wraps its trigger in a `UTooltip` (`:text="item.label"`, `:content="{ side: 'right', sideOffset: 10 }"`, `:delay-duration="150"`) so the icon names itself on hover. Style via the global `.admin-nav-tooltip` class passed as `:ui="{ content: 'admin-nav-tooltip' }"` — elevated surface (`--color-bg-elevated` + `--color-border` + `--shadow-lg`), `12px`/500 text, `8px` radius. Nuxt UI teleports the tooltip to `<body>`, which is why it works despite the rail's `overflow` clip and why it must carry its own tokened surface instead of inheriting from the sidebar. Don't fall back to the native `title` attribute (slow, unstyled, double-tooltips against this one). `team.vue` wraps each page's `NuxtLink`; `admin.vue` wraps a `<div>` around each module's flyout trigger (so the tooltip and the popover don't share one trigger element) and passes `:disabled` while that module's flyout is open.

**Header brand marker.**
- Uses the shared `<BrandMark to="/admin" wordmark="Admin Portal" />` (default variant — same `size-7.5` icon + `text-[15px]` wordmark as the public navbar) so the favicon + drop-shadow glow + gradient text treatment stay visually identical to public.
- The `wordmark` prop is the only override; defaults to "Axel Nova Ventures" for public layouts, set explicitly per layout when it differs.
- `to` points at `/admin`, not `/`, so clicking the brand returns to the admin dashboard.
- Do not reintroduce a custom orb/aurora wrapper around the favicon — the brand-logo-glow drop-shadow on `BrandMark` is the canonical treatment everywhere it appears.

**Browser tab title.**
- The admin layout sets `useHead({ title: 'Admin Portal' })` once. **Per-page admin files do not set their own `title`** — relying on the layout keeps the tab title stable as the user moves between admin sections (Dashboard, Quotations, Orders, …). If you genuinely need a per-page title for SEO or external linking, that's a sign the page isn't really admin-internal — reconsider whether it should live under the admin layout.
- Login (`/admin/login`) is the exception — it uses a different layout (pre-auth) and keeps its own title.

**Phone navigation** (`< md`; replaced the floating hamburger drawer in Dec 2026 — behaviour in ADMIN-COMPONENTS.md § Phone navigation). No sidebar and no hamburger on phones.
- **Header** is a three-column grid (`1fr auto 1fr`) so the middle is truly centred: `.admin-header-icon` (40px, logo mark → Dashboard, or `chevron-left` → More) · `.admin-section-btn` (17px / 600, `-0.02em`, pill hit area, `--color-text-tertiary` chevron that turns 180° when open) · the 36px round theme button. No profile button below `md`.
- **Section panel** `.admin-drop`: fixed at `top: 3.5rem`, full width, `--color-bg`, bottom radius `26px`, `--shadow-lg`, z-36 over a `rgba(0,0,0,0.28)` scrim (z-35). The header's `border-color` goes transparent while it's open so the two read as one surface. Rows are `.admin-menu-row` (52px, 30px `--color-bg-secondary` icon tile, `15px`/500) with `14px` radius; the current page is accent text + accent-soft tile + a `check`. Close affordance: `.admin-drop-grabber` (36×4 `--color-border-strong`). Motion: `clip-path` inset from the top + `translateY(-10px → 0)`, 0.32s `cubic-bezier(0.16, 1, 0.3, 1)`, reversed in 0.18s; scrim fades 0.2s; none under reduced motion.
- **Bottom bar** `.admin-tabbar`: fixed, `left/right: 12px`, `bottom: max(12px, env(safe-area-inset-bottom))`, `max-width: 520px` centred, `--color-bg-elevated` + hairline + `--shadow-md`, `28px` radius, `6px` padding, one equal column per tab (`grid-auto-flow: column` — five today: Dashboard, three picked modules, More). `.admin-tab`: 56px, `22px` radius, `size-5.5` icon over an `11px`/500 label in `--color-text-secondary` (truncates rather than wrapping at 360px); active = `--color-accent-soft` fill + accent + 600; `:active` scale 0.96. z-30, so modals (z-40 and up) and bottom sheets always cover it. Hide it with `md:hidden` on a **wrapper**, never on `.admin-tabbar` itself: the class sets `display`, and unlayered `main.css` rules beat Tailwind's layered utilities, so the bar would show on desktop. `.admin-tabbar-preview` puts the same bar in the page flow (Settings) with `--shadow-sm`; an unpicked slot is `.admin-tab[data-empty]` in `--color-text-tertiary` with `circle-dashed`.
- **More page** lists: `.admin-menu-label` (11px uppercase tertiary, `0.06em`) over `.admin-menu-list` (`--color-bg`, hairline, `16px` radius; rows separated by an inset hairline from `56px`, where the label starts). `.admin-menu-row-danger` centres Sign out in `--color-danger` with a `--color-danger-soft` hover. `.admin-search`: 44px, `12px` radius, accent border + `--shadow-glow` on focus, 16px input text (no iOS zoom).
- **Clearance.** Page containers keep `pb-24` on phones (clears the 82px bar); `<main>` adds `1rem` + the safe-area inset.

### 12.10 Mobile responsiveness baseline

Admin is used on mobile too. Every new admin page must be usable at **375px** (iPhone SE) and **414px** (iPhone 14 Pro). The patterns below are mandatory, not optional.

**Container padding.** Use `max-w-[7xl|3xl] mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32`. Never `px-6` alone — that wastes 12px per side on tiny screens. Page `<h1>` is `text-[24px] md:text-[28px]`; the header row below it is `mb-6 md:mb-8`.

**Mobile-only changes never touch desktop.** Tweak existing elements with `max-md:` variants (or a base value plus an `md:` restore), add mobile-only markup inside `md:hidden`, or put scoped CSS in `@media (max-width: 767.98px)`. `.btn-pill`, `.contact-input`, `.status-pill`, `.standard-pill` and `.confirm-*` are unlayered in `main.css`, so they beat Tailwind utilities — overriding their height/padding needs the important form (`max-md:h-10!`) or scoped CSS.

**No iOS focus-zoom.** Inside `.admin-shell` (the admin layout root), `main.css` sets `.contact-input`, `textarea` and `select` to `16px` below `md`. Bare `<input>`s outside `.contact-input` need their own `max-md` 16px rule.

**Mobile touch + layout conventions.**
- Primary controls are ≥ 40px tall on mobile; small icon buttons get a 36–40px hit area. Cards that navigate get `active:` feedback (touch has no hover).
- The header's primary action goes full-width below `md`; two header actions split the row evenly.
- Modals/dialogs become bottom sheets below `md` (anchored bottom, rounded top, `max-h-[90dvh]` internal scroll, footer buttons split evenly, `env(safe-area-inset-bottom)` padding).
- Stat tiles stay `grid-cols-2` on phones with `p-4` and ~24px figures; long money values must not overflow a half-width tile at 360px.
- Long reference codes, emails and slugs get `break-all` / `wrap-anywhere` or `truncate`.
- The other surfaces (Website · Team workspace · Partner sign-in) are the **Pages** nav module on every screen size — no header pills — drawn through `<AdminNavLink>` with a trailing `arrow-up-right`; on phones they and Sign out live on the More page (`/admin/more`) as `.admin-menu-row`s; Sign out is `.admin-menu-row-danger`.

**Desktop table surface.** The `hidden md:block` table wrapper uses the global `.admin-table-card` class (in `main.css`) — a solid elevated card (`--color-bg-elevated`) with `--shadow-sm`, a `--color-bg-secondary` header band, and `16px` radius. Do **not** leave the table transparent over the page background; it reads as one flat tone. Each `<tbody>` row uses `.admin-table-row` (handles the bottom hairline, `cursor-pointer`, subtle `--color-bg` zebra on even rows, and a `--color-accent-soft` hover) — drop the old per-row `border-b cursor-pointer hover:bg-(…)` utilities and the inline `border-color`/header `background` styles. All five admin lists (dashboard, inquiries, quotations, orders, referrals) share these two classes; keep them in sync there.

**Tables → cards on mobile.** Tables become unusable below `md`. Render the same data twice: a `<table>` wrapped in `hidden md:block` for desktop, and a `md:hidden space-y-2.5` card list for mobile. Each mobile card is a single `<button>` (whole card is clickable, navigates to the row's detail page) with this layout:

```
┌──────────────────────────────────────┐
│ [primary id]            [status pill] │
│ Name                                  │
│ subtitle (email / hint)               │
│ ─────────────────────────────────── │
│ [primary value]      [secondary]      │
│ [date / footer text]                  │
└──────────────────────────────────────┘
```

Class scaffold:

```vue
<button class="w-full text-left rounded-xl border p-4 transition-colors hover:bg-(--color-bg-secondary)"
  @click="navigateTo(detailUrl)">
  <div class="flex items-start justify-between gap-3 mb-2"><!-- id + status --></div>
  <p class="text-[13px] font-medium">…name…</p>
  <p class="text-[11px] mb-3" style="color: var(--color-text-tertiary)">…subtitle…</p>
  <div class="pt-2 border-t" style="border-color: var(--color-border)">
    <!-- value + meta footer -->
  </div>
</button>
```

The desktop table still gets `<div class="overflow-x-auto">` inside the outer rounded card — it's the safety net if anyone forgets to add the mobile cards.

**Don't use `display: table` media-query swaps** — duplicating the markup keeps the desktop and mobile layouts independent (different copy, different ordering) without shoehorning a table cell into a stacked card via CSS gymnastics. Yes, the data appears twice in the DOM. That's the trade.

**Action button rows.** Right-aligned action groups (Active switch / Edit icon etc.) must wrap to a new row at narrow widths instead of crowding the title. Use `w-full sm:w-auto sm:shrink-0 justify-end` on the button container, and `flex flex-wrap items-center gap-3` on the parent row. Mobile gets buttons on row 2 right-aligned; desktop keeps them inline.

**Detail-page sidebars.** Use `grid lg:grid-cols-[1fr_300px] gap-8 items-start` — `grid` alone (no `grid-cols-X`) renders a single column, so children stack naturally below `lg`. Don't add `sm:grid-cols-1` (redundant).

**Popover dropdowns** must not overflow the viewport. The global `.standard-select-panel` already has `max-width: calc(100vw - 24px)` for safety. If you build another floating panel, replicate that clamp.

**Form rows.** `grid sm:grid-cols-2 gap-4` is the standard two-column form pattern — always with the `sm:` prefix so it stacks at mobile. `grid grid-cols-2` alone (no `sm:`) is forbidden.

**Action buttons in detail pages** (status pickers, etc.) must already use the pill-button group (12.6), which wraps via `flex flex-wrap`.

**Button icon spacing.** `.btn-pill` carries a built-in `gap` (≈8px) so a `<UIcon>` never sits flush against the label — write `<UIcon … /> Label` and the gap is handled. Don't add manual spacer spans / `&nbsp;`; only add a `gap-*` utility on the button when a specific tighter/looser gap is wanted (it overrides the base).

**Search bars** in admin index pages must use [`<AdminExpandingSearch v-model=… placeholder=… />`](frontend/app/components/admin/ExpandingSearch.vue), not a raw `<input type="search">`. Default state is an icon-only round button (~36px); clicking it slides the input open and auto-focuses it. Blurring an empty input collapses back to the icon. Pre-filling `v-model` from a query string opens the input on mount automatically. Reasons:
- At mobile widths the full-width search input dominates the filter bar; the icon recovers that space.
- Most admin queries are quick "open the page → maybe search" — the icon expresses that intent better than a permanently-open field.
- Escape clears + collapses (`@keydown.escape="clearAndCollapse"` is built-in).

**Audit before merging.** Open the page at 375px (Chrome DevTools mobile preset). Look for: horizontal scroll on the body, action buttons overlapping titles, modals/popovers running off-screen, sticky panels covering content. Fix before merging.

### 12.11 List filter row (standard)

Every admin index page uses the **same filter row** so they read identically — `flex flex-wrap items-center gap-3` containing, in order:

1. [`<AdminExpandingSearch>`](frontend/app/components/admin/ExpandingSearch.vue) — left.
2. [`<AdminFilterMenu>`](frontend/app/components/admin/FilterMenu.vue) — a funnel button beside the search that opens a popover holding the page's **secondary** filters (type / method / gateway …), each an [`<AdminFilterPills>`](frontend/app/components/admin/FilterPills.vue) group (§12.6). Pass `:active-count` (count of non-empty secondary filters) for the badge + accent state and `@clear` to reset them. Omit it entirely when a page has no secondary filters (e.g. Orders).
3. [`<AdminStatusFilter>`](frontend/app/components/admin/StatusFilter.vue) — **right**, via `class="ml-auto"`, carrying `:total` (record count) + the primary Status filter.

`Total | Status` always lives on the right and nothing else does; everything page-specific collapses into the funnel, keeping the row uncluttered on a wide screen.

**On a phone (< md) the row is search + [`<AdminFilterSheet>`](frontend/app/components/admin/FilterSheet.vue).** Dropdowns stack into extra rows on a phone, so every control in 2–3 (and any inline filter pills, like the Users roles) takes `max-md:hidden`, and the page lists the same filters again inside the sheet — status first, each an `AdminFilterPills` group (`multiple` for a multi-select status). The sheet puts a round filter button (badge = filters in use) at the right of the search and `Total n` on the line below, right-aligned (a row with no search passes `inline-total`); the button opens a bottom sheet where taps apply at once and **Show n results** closes it. Pass `:active-count` (every filter off its default, status included), `:total`, and `@clear` resetting all of them. The search takes the free width (`max-md:flex-1` is built into `AdminExpandingSearch`). Desktop is unchanged.

**Loading placeholders.** While a card's data loads, stand in for it with the `.skeleton` block (`main.css`: `--color-bg-secondary`, one shared pulse, still under reduced motion), sized with utilities (`skeleton h-4 w-24`), shaped like what will land — figure, rows, chart. Not a "Loading…" line. The dashboard's cards are the reference.

### 12.12 Query-param pill tabs

The standard "hub page with switchable views" pattern — introduced by the `/admin/referrals` merge (Task 2 of the portal restructure, merging the old `/admin/referral-partners` pages in as a "Referrers" tab alongside "Referrals"). Use this whenever an admin page needs 2–4 mutually-exclusive views of related data on one URL, instead of a native `<select>` or a router-tab library component.

**Anatomy:** a bounded segmented track (`.tab-track`), not a loose row of pills — this is what reads as a single control rather than a filter group (contrast with §12.6, which is intentionally unbounded). Each `.tab-pill` is a plain `<button>`; the active one gets an elevated `--color-bg-elevated` fill + `--shadow-sm`, matching the "hotel lobby" restraint (no accent color, no underline animation — just a subtle raised state).

```vue
<div class="tab-track" role="tablist" aria-label="…">
  <button
    v-for="tab in TABS" :key="tab.value" type="button" role="tab"
    :aria-selected="activeView === tab.value"
    class="tab-pill"
    @click="setView(tab.value)"
  >{{ tab.label }}</button>
</div>
```

**State contract — query-param is the single source of truth:**
- Tab state lives in `?view=<value>`, read via `computed(() => normalizeView(route.query.view))` — not a separate `ref` kept in sync with a watcher. One source of truth avoids drift bugs.
- `normalizeView()` maps anything that isn't a recognised value (missing, malformed, stale) to the **default** — the first tab. Never throw or redirect on a bad param; just render the default.
- Switching tabs calls `router.replace({ query: { ...route.query, view } })` — **replace, not push**, so clicking between tabs doesn't spam browser-back history with one entry per click.
- Because `route.query` is populated from the request URL during SSR, a hard refresh on a deep link (`/admin/referrals?view=referrers`) renders the correct tab server-side — no client-only flash.

**Where it applies today:** `/admin/referrals` (`Referrers` | `Referrals`, default `Referrers`) and `/admin/collaborations` (`Partners` | `Applications`, default `Partners`). `.tab-track` / `.tab-pill` are **global classes in `main.css`** — promoted from the Referrals page's scoped styles once Collaborations became the second user (the §12.9 precedent: single-use patterns stay scoped, promote once a second page needs them). Never re-declare them in a page's `<style scoped>`: a page that uses the markup without the styles renders bare text.

**Count badge:** `<span class="tab-count">2</span>` after a tab's label shows something waiting in that view (e.g. new partnership applications) — accent-soft pill, tabular numbers. Hide it at zero, and give it an `aria-label` ("2 new").

### 12.13 Slideover panel

A right-edge overlay for a detail view that's one click deep from a list row, without leaving the list — introduced by the same `/admin/referrals` merge (the old `/admin/referral-partners/[id].vue` full page became the Referrers tab's slideover). Chosen over `@nuxt/ui`'s `USlideover` because this codebase has no prior `USlideover` usage and its theming is Tailwind-slot based (`ui` prop overrides), which fights the CSS-var token system rather than consuming it; the bespoke `Teleport` + scrim + sliding-panel shape was already proven on this exact page (the quotation-picker drawer in `referrals/[id].vue`) and on confirm dialogs across admin pages, so generalising that shape keeps one visual language instead of introducing a second.

**Anatomy:**
- `Teleport to="body"` + `<Transition name="slideover">` wrapping a scrim (`.slideover-scrim`, `rgba(0,0,0,0.4)` + `blur(3px)`, click-through only via `@click.self` so clicks inside the panel don't close it) and the panel itself (`.slideover-panel`, `width: 100%; max-width: 480px`, right-aligned via the scrim's `flex justify-end`, `height: 100%`, `box-shadow: var(--shadow-lg)`).
- Panel structure: `.slideover-head` (title/subtitle + `.slideover-close` circular icon button) → `.slideover-body` (`flex: 1; overflow-y: auto`) for the actual content.
- At 375px the panel is naturally full-bleed (`100%` < `480px` cap); no separate mobile layout needed — this is why the pattern works without a `hidden md:block` / `md:hidden` split.

**Motion:** dashboard register (§8) — scrim opacity `0.3s ease`, panel `transform: translateX(100% → 0)` over `0.35s cubic-bezier(0.32, 0.72, 0, 1)` (same curve as the quotation-picker drawer). Honor `prefers-reduced-motion: reduce` (drop both transitions).

**Layering with a confirm dialog.** If an action inside the slideover needs a confirm-before-act step (e.g. approve / reset passcode), the confirm overlay must sit *above* the slideover: slideover scrim `z-index: 90`, confirm overlay `z-index: 100` (same two-layer convention as the tie/untie confirm above the quotation-picker drawer in `referrals/[id].vue`). Wire `Escape` to close the topmost layer first (confirm, if open) before the slideover.

**Where it applies today:** `/admin/referrals` (Referrers tab → referrer detail), `/admin/tasks` (create/edit task panel — second adopter, Task 5), `/admin/announcements` (create/edit panel — third adopter, Task 6), and `/admin/users` (create/edit user panel — fourth adopter, Task 8; same class names + motion, CSS still scoped per page). Four scoped copies now exist, which is the trigger point for the "next page that adopts it" promotion rule above — promoting `.slideover-*` to global classes in `main.css` and stripping all four scoped copies is queued as a follow-up sweep, not done in this pass.

### 12.14 Team kanban board

The `/team/tasks` board (Task 5 — the tasks engine). Three **work** columns only — **Available → In progress → Complete** — moved by buttons, not drag-and-drop (premium-minimal, and buttons survive 375px + screen readers where DnD doesn't). **Payment is a card badge, never a column**: most tasks carry no extra pay, so a "payment" column would sit empty and misread the board as a money pipeline. The badge is the `TaskPayBadge` primitive (§7): `none` renders nothing; `pending`/`paid` render the RM amount + state chip (warning / success).

**Tokens (`main.css`, light + `.dark`):** the `--kanban-*` family — `--kanban-col-bg` / `--kanban-col-border` (columns are quiet sunken wells) and `--kanban-card-bg` / `--kanban-card-border` (cards are elevated surfaces that pop off them, `--shadow-xs`). Never hardcode these surfaces.

**Anatomy:** `.kanban-col` (16px radius well, 12px padding) → `.kanban-col-head` (icon + label + `.kanban-count` chip) → a `flex flex-col gap-2.5` stack of `.kanban-card`s (12px radius, 14px padding). Card contents top-to-bottom: title (13px semibold), 2-line clamped description, `.kanban-card-meta` row (priority tint chip from `data/tasks.ts`, relative deadline — overdue reads `--color-danger` — duration estimate, `TaskPayBadge`), then the action button(s).

**Column semantics + actions:**
- **Available** = the shared pool (open + unassigned, action **Pick up** → claim: assignee=me + in_progress in one gesture) *plus* my admin-assigned-but-unstarted tasks, listed first with an "Assigned to you" tag and a **Start** action.
- **In progress** = my in-flight tasks. **Complete…** opens a dialog with a *required* note textarea (the note becomes a timestamped line on the task log); **Release** returns the task to the pool (unassigns).
- **Complete** = my `completed` / `payment_pending` / `paid` tasks — read-only cards at `opacity: 0.82`, status via `StatusPill type="task"`.

**Responsive:** desktop is a 3-col grid (`grid-cols-1 md:grid-cols-3`); below 768px the columns **stack vertically, Available first** — chosen over horizontal scroll-snap because a single scroll axis is calmer and the pool ("what can I grab?") deserves the first screenful.

**A stale claim** (someone else picked the task up first) surfaces as a 409 → error toast + board refetch; the card simply disappears.

### 12.15 Team calendar

The `/team/calendar` month view (Task 5) — a **view over the tasks table** (deadlines + completed dates), no table of its own. Data comes from the same `GET /v1/team/tasks` feed as the kanban.

**Tokens (`main.css`, light + `.dark`):** the `--calendar-*` family — `--calendar-cell-bg` / `--calendar-cell-muted-bg` (in-month vs neighbour-month cells), `--calendar-grid-border`, `--calendar-today-ring` (accent circle on today's day number / accent border on today's agenda card), and the chip pair `--calendar-chip-mine-{fg,bg}` (accent — my tasks) vs `--calendar-chip-pool-{fg,bg}` (neutral — unclaimed pool tasks), so "mine vs could-be-mine" is one glance.

**Anatomy:** header row = title + month nav (`.cal-nav-btn` circular prev/next + a ghost **Today** pill + the month label). Desktop grid: Monday-first 7-col, weekday header strip, `.cal-cell` (min-height 96px) holding `.cal-daynum` (today gets the ring fill) and up to **3** `.cal-chip`s (truncated title + a 5px priority-tinted dot from `data/tasks.ts`) with a "+n more" overflow line. Below the grid, a **Completed in {month}** log: one row per task completed in the visible month — check icon + title + `TaskPayBadge` + completion date — inside a divided `--color-bg-elevated` card.

**Responsive:** below 768px the grid gives way to a **stacked agenda list** (only the days of the visible month that carry deadlines, each a card with its chips; today's card border uses the today ring token) — chosen over dots-in-a-grid because a list needs no tap-to-reveal step at 375px.

### 12.16 Data-table row actions

Row action buttons in the admin data tables (§12.9) use `.btn-table-action` (in `main.css`), **not** the full-size `.btn-pill` — the base pill is 44px tall with 24px padding and reads oversized inside a dense cell. `.btn-table-action` is a small (28px) bordered pill of `icon + label`: neutral by default (Edit, Reset), `.is-accent` for positive actions (Approve, Reactivate, Mark paid), `.is-danger` for destructive ones (Deactivate, Delete). The accent/danger variants use **soft tints** (`--color-accent-soft` / `--color-danger-soft`), never the heavy filled-variant drop-shadows, so a row of actions stays quiet.

**Rules:**
- Every action is `<UIcon name="i-lucide-…" class="size-3.5" /> Label` — icon **and** wording (no icon-only buttons in tables; they read as ambiguous). Common map: Edit → `pencil`, Delete → `trash-2`, Deactivate → `user-x`, Reactivate → `user-check`, Approve → `check`, Reset → `refresh-cw`, Mark paid → `banknote`.
- Any table with row actions carries an **"Actions"** column in its `<th>` list (last column).
- `:disabled` is handled by the class (opacity + `not-allowed`) — don't add manual `opacity-*` / `cursor-not-allowed` utilities.
- Applies today to `/admin/{users, tasks, referrals, announcements}` — the only admin tables with per-row buttons (every other list opens on row-click).

### 12.17 Revision tabs

A record with numbered versions (a quotation's R1 · R2 · …, [QUOTATION-REVISIONS.md](../global/QUOTATION-REVISIONS.md)) shows one tab per version above the page body — `AdminQuotationRevisionTabs`: a row of small bordered pills, each the mono label + its `AdminStatusPill`. The **current** version (the one the record presents / the order runs on) is **bold**; the **selected** one takes `--color-accent` border + `--color-accent-soft` fill. Hidden while there is only one version. Overflow scrolls horizontally (`data-lenis-prevent`) rather than wrapping; mobile taps are `py-2`. Selecting a tab re-fetches that version (`?revision=N`) in place — the URL deep-links it. Version-changing actions (Revise / Discard) live in the page's own action area, never on the tabs.

### 12.18 Listing Active switch + delete on the detail page

Grouped admin listings (today `/admin/services`) show visibility as a **borderless switch** in the row's action group, not an "Inactive" badge — `AdminActiveSwitch` ([components/admin/ActiveSwitch.vue](../../frontend/app/components/admin/ActiveSwitch.vue)). It is the §12.2 switch (`2.25rem × 1.25rem` track, white `size-4` knob) plus the word **Active**, with no box around it. On: `--color-success` track, `--color-text` label. Off: `--color-switch-off-track` track, `--color-text-tertiary` label — never opacity-dimmed. `role="switch"` + `aria-checked`, and the `label` prop names what it shows ("Websites on the public services page").

**Edit is a pencil icon** on these listings (`i-lucide-pencil` `size-4` in a borderless `size-8` / `max-md:size-9` square, hover tint only) with `aria-label` + `title` "Edit {name}". This is the one exception to §12.16's no-icon-only rule: the row has a single icon action next to a labelled switch, so it can't be misread.

**Add a child from the list's last row.** Each group ends with a full-width **+ New package** row (`i-lucide-plus` + label, `--color-accent` text, `12px font-medium`) on a **transparent** background — a `border-t` separates it from the last package, hover/press tints `--color-bg-secondary`. It shows on empty groups too (under "No packages yet."), and it pre-selects the group (`/admin/services/packages/new?category={id}`).

**Behaviour contract:**
- The switch only emits `toggle`; the page owns the request (`PATCH /v1/admin/service-{categories,packages}/{id}/active` — `active` alone, never a full-form PUT), the optimistic flip, the revert + error toast on failure, and `busy` (disables the switch until the request settles).
- Confirm (via `useConfirm` + `AdminConfirmDialog`) when the flip **cascades** — a service category takes its active packages with it, both ways. A single row with no cascade (a package) flips straight away and the toast says where it landed ("goes public when *Websites* does" when its category is hidden).
- Keep any badge the switch can't express — a package that is Active but in a hidden category still shows **Hidden via service**.

**Delete lives on the detail page, not the listing.** The listing's actions are the Active switch and the Edit icon only. The edit page ends with a bordered **Delete {entity}** card below everything else (`--color-bg-elevated`, title + one line on what goes with it and "switch Active off instead" as the reversible alternative) and a `btn-pill-danger` with `i-lucide-trash-2`, behind a `danger` `AdminConfirmDialog`. Hidden on `/new`. After deleting, return to the listing with a success toast.

---

## 13. Updating this doc

Whenever a new token, component, or motion rule is introduced:
1. Add it to `app/assets/css/main.css`.
2. Document it here in the matching section.
3. Note the rule in `.claude/CLAUDE.md` if it's a "do not break" invariant.

The system stays useful only if every contributor (including future-you) can read this file and rebuild any view without guessing.
