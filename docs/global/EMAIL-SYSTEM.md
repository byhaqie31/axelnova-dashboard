# Email System

How the dashboard sends email, what it sends, how delivery is tracked, and how to add a new email. Design spec: [2026-10-11-email-foundation-design.md](../superpowers/specs/2026-10-11-email-foundation-design.md). Visual design: the owner's kit in [email-kit/](./email-kit/).

## At a glance

```
 Controller / Job / Scheduler ──▶ Mail::to()->send(new XyzMail)   (queued)
                                         │
 queue worker ──▶ Laravel mailer ──▶ failover: [ resend → hostinger ]
        │                │                │ each route notes its name (RouteTaggingTransport)
        │                └─ MessageSent ──┴──▶ EmailLogger ──▶ email_logs (sent)
        └─ final job failure ────────────────▶ EmailLogger ──▶ email_logs (failed) ──▶ owner alert

 Resend ──webhook──▶ POST /api/v1/webhooks/resend ──▶ verify ──▶ match row ──▶ advance status ──▶ owner alert on problems
 Admin record page ──▶ GET /api/v1/admin/emails ──▶ AdminEmailHistory panel
 /admin/emails     ──▶ GET /api/v1/admin/emails (no record) ──▶ every email ever sent
```

- **Sender:** `no-reply@axelnova.tech`. `axelnova.tech` is the email domain; `axelnovaventures.com` is the website only.
- **Routes:** Resend over SMTP (`smtp.resend.com:587`) is primary, the Hostinger mailbox SMTP is the automatic backup (`MAIL_MAILER=failover`). Not Resend's HTTP API: `api.resend.com` sits behind Cloudflare, which the VPS can't reliably reach. Dev stays on Mailtrap (`MAIL_MAILER=smtp`); tests use `array`.
- **Everything is queued.** No email carries a password or passcode — account emails carry a one-time link instead (see [Credential links](#credential-links-phase-2)).
- **Every send is logged** in `email_logs`; Resend's reports advance its status; the owner is alerted when a client/partner/team email bounces, is marked as spam, or finally fails.
- **Our log is the history, not Resend.** Resend keeps an email (content included) for **30 days** on Free / Pro / Scale, then it is gone from its dashboard and API. `email_logs` is never pruned, so `/admin/emails` lists every email from the first one; and since 2026-12 the email itself is saved as it leaves ([Saved content](#saved-content-email_log_bodies)), so "View email" works long after Resend has dropped it. Emails sent before that keep only their record (recipient, subject, type, status, route, related record).
- **Inbound mail never touches Resend.** The root MX stays on Hostinger, so replies and incoming mail land in the Hostinger mailboxes; Resend's Receiving tab is empty by design.

## Email catalog

The single list lives in [`EmailCatalog`](../../backend/app/Support/Mail/EmailCatalog.php) (label, audience, template, subject) — **31 types**. "Live" = sent today; a phase number = template built, trigger arrives in that phase; "Retired" = removed from the catalog (numbering kept so it still matches the email kit).

| # | Type | Template | Audience | Sent when | Related record | Status |
|---|---|---|---|---|---|---|
| 1a | ~~`quotation.estimate`~~ | — | client | ~~Quote-builder submit~~ — the public quote funnel (`POST /v1/quote-requests`) was retired; the admin Send (1b) is the only client quote email. Design kept in `email-kit/01a-estimate.html` | Quotation | Retired 2026-10-12 |
| 1b | `quotation.sent` | `emails.quotation.sent` | client | Admin "Send" on a quotation | Quotation | Live |
| 2 | `inquiry.received` | `emails.inquiry.received` | client | Contact / quote / partner / collaboration form | Inquiry | Live |
| 3 | `invoice.sent` | `emails.invoice.sent` | client | Admin "Send" on an invoice | Invoice | Live |
| 4 | `feedback.request` | `emails.feedback.request` | client | Admin requests feedback (manual only) | Feedback | Live |
| 5 | `order.confirmed` | `emails.order.confirmed` | client | Quote accepted | Order | Phase 3 |
| 6 | `payment.receipt` | `emails.payment.receipt` | client | Payment recorded | Payment | Phase 3 |
| 7 | `payment.refund` | `emails.payment.refund` | client | Refund recorded | Payment | Phase 3 |
| 8 | `order.started` | `emails.order.started` | client | Order → in progress | Order | Phase 3 |
| 9 | `order.delivered` | `emails.order.delivered` | client | Order → delivered | Order | Phase 3 |
| 10 | `order.completed` | `emails.order.completed` | client | Order → completed (carries the feedback button) | Order | Phase 3 |
| 11 | `order.cancelled` | `emails.order.cancelled` | client | Order → cancelled | Order | Phase 3 |
| 12 | `invoice.due_soon` | `emails.invoice.due-soon` | client | Before the due date (scheduled) | Invoice | Phase 5 |
| 13 | `invoice.overdue` | `emails.invoice.overdue` | client | After the due date (scheduled) | Invoice | Phase 5 |
| 14 | `quotation.expiring` | `emails.quotation.expiring` | client | Before a quote expires (scheduled) | Quotation | Phase 5 |
| 15 | `referral.received` | `emails.referral.received` | partner | Referral submitted | Referral | Live |
| 16 | `referral.update` | `emails.referral.update` | partner | Referral status changes | Referral | Phase 4 |
| 17 | `referral.commission` | `emails.referral.commission` | partner | Admin commission button | Referral | Live |
| 18 | `partner.passcode` | `emails.partner.passcode` | partner | Partner approved, or staff resend while no passcode is chosen yet — set-up link (72h) | ExternalAccount | Live |
| 19 | `partner.reset_confirm` | `emails.partner.reset-confirm` | partner | Partner "forgot passcode", or staff "Send reset link" — reset link (60 min) | ExternalAccount | Live |
| 20 | `team.welcome` | `emails.team.welcome` | team | Teammate created, or founder resend while set-up is pending — set-up link (72h) | User | Live |
| 21 | `team.password_reset` | `emails.team.password-reset` | team | Teammate "forgot password", or founder "Send reset link" — reset link (60 min) | User | Live |
| 22 | `task.assigned` | `emails.team.task-assigned` | team | Task assigned | Task | Phase 6 |
| 23 | `payroll.payslip` | `emails.team.payslip` | team | Payroll settled | PayrollEntry | Phase 6 |
| 24 | ~~`quotation.new_lead_alert`~~ | — | admin | ~~Quote-builder submit~~ — retired with the public quote funnel; new leads arrive as inquiries (25) | Quotation | Retired 2026-10-12 |
| 25 | `inquiry.new_alert` | `emails.admin.new-inquiry` | admin | Any inquiry form (Reply-To = the inquirer) | Inquiry | Live |
| 26 | `partner.reset_alert` | `emails.admin.partner-reset` | admin | A partner set a new passcode through a reset link (after the change) | ExternalAccount | Live |
| 27 | `team.reset_alert` | `emails.admin.team-reset-request` | admin | A teammate set a new password through a reset link (after the change) | User | Live |
| 28 | `system.delivery_alert` | `emails.admin.delivery-alert` | admin | A client/partner/team email bounced, was marked spam, or failed | EmailLog | Live |
| 29 | `referral.new_alert` | `emails.admin.new-referral` | admin | Referral submitted | Referral | Phase 4 |
| 30 | `feedback.submitted_alert` | `emails.admin.feedback-submitted` | admin | Client submits feedback | Feedback | Phase 4 |
| 31 | `quotation.expired_alert` | `emails.admin.quote-expired` | admin | Quote expired without a reply (scheduled) | Quotation | Phase 5 |
| 32 | `admin.account_recovery` | `emails.admin.account-recovery` | admin | "Forgot password?" on `/admin/login` — reset link (60 min) | User | Live |

> **Deferred balance invoices are never chased.** The deferred balance phase's invoice has no due date and is never overdue ([PAYMENTS-LEDGER.md § Deferred balance](./PAYMENTS-LEDGER.md#deferred-balance)). When the Phase 5 due-soon / overdue sweeps are built, select from `Invoice::chaseable()` (issued, dated, not deferred) — never a bare `status = issued`. `InvoiceMail` already drops the "Due" line when `due_at` is null.

Tooling mails outside the catalog: `PreviewMail` (`mail:preview`) and `TestMail` (`mail:test`) — the log files them under their class name.

## Templates

- **Layouts** — `resources/views/emails/layouts/client.blade.php` (accent bar, logo header, company footer, founder sign-off) and `internal.blade.php` (ink bar, "Internal" tag, no sign-off). Admin-audience emails use internal; everything else client.
- **Blocks** — one anonymous component per kit block in `resources/views/emails/blocks/` (`heading-intro`, `heading-intro-internal`, `next-steps`, `order-tracker`, `summary-table`, `highlight-panel`, `section-label`, `line-items`, `main-button`, `whatsapp-button`, `warning-box`, `paragraph`, `signature`, `spacer`, `logo-header`). Used as `<x-email::blocks.summary-table :rows="…" />`. Markup is the kit's, verbatim — tables + inline styles, 600px, one 620px breakpoint. **No Tailwind, flex or grid.**
- **Config — one place each** ([`config/email_design.php`](../../backend/config/email_design.php)): the accent colour, the logo (a PNG at `frontend/public/email/axn-mark.png`, absolute URL via `EMAIL_LOGO_URL`), the signature identity and the footer company details. Bank details come from `DocumentMapper::BANK` (shared with the PDFs).
- **Data** — templates take presentation-ready values (formatted with [`EmailFormat`](../../backend/app/Support/Mail/EmailFormat.php): `RM 6,500`, `10 Nov 2026`); each mailable maps its models in `viewData()`. Rows/blocks whose value is missing are hidden. Two traps: Laravel injects its own `$message` into mail views (never name template data `message`), and a mailable's public properties would override `with` data — `KitMailable::buildViewData()` makes `viewData()` win.
- **Plain text** — every email gets a text part generated from its HTML at send time ([`HtmlToText`](../../backend/app/Support/Mail/HtmlToText.php)), so all mail is multipart.
- **Fidelity** — `tests/Feature/Mail/*FidelityTest` + `QuoteEmailsTest` + `InquiryAndInvoiceEmailsTest` render the mocked emails with the kit's sample data and compare them to the kit files (byte-identical copies in `backend/tests/Fixtures/email-kit/`).

## The email log (`email_logs`)

One row per email that left (or definitively failed to leave). Written by the auto-discovered listeners in `app/Listeners/Mail` (`StampMessageId`, `RecordSentEmail`, `RecordFailedQueuedEmail`) via [`EmailLogger`](../../backend/app/Services/Mail/EmailLogger.php), plus the `failed()` hooks on our email jobs. Logging never blocks a send — listener errors are reported, not thrown.

| Column | Meaning |
|---|---|
| `type`, `audience` | Catalog type and audience (client · partner · team · admin) |
| `related_type`, `related_id` | Short alias (`EmailLog::RELATED`: quotation, invoice, inquiry, …) + id — not a global morph map |
| `to_email`, `to_name`, `subject` | As sent. The content lives in `email_log_bodies` (below) |
| `route` | `resend` / `hostinger` (or the mailer name in dev/tests); null for `failed` |
| `status`, `status_detail` | See below; the detail holds the bounce/failure reason |
| `message_id` | The `<uuid@axelnova.tech>` Message-ID we stamp on every email |
| `provider_id` | Resend's email id — from the SMTP reply if present, else from the first matched report |
| `triggered_by` | The admin/team user whose request caused it (Laravel `Context`, carried into queued jobs by the `RecordMailActor` middleware); null = automatic |
| `sent_at`, `status_changed_at`, `alerted_at` | |

**Statuses move forward only:** `sent` 0 → `delayed` 1 → `delivered` 2 → `bounced` / `failed` 3 → `complained` 4. A report with an equal or lower rank changes nothing, so late or repeated reports are harmless.

## Saved content (`email_log_bodies`)

What each email said, captured as it leaves — `EmailLogger::recordSent()` saves it right after the log row, from the same Symfony message that went on the wire. One row per `email_logs` row ([`EmailLogBody`](../../backend/app/Models/EmailLogBody.php)), kept in its own table so the log list never loads bodies. Live since 2026-12; emails sent earlier have no row (`has_content: false`), and there is no backfill — Resend's copies are out of reach from the VPS and gone after 30 days anyway.

| Column | Meaning |
|---|---|
| `html`, `text` | The email's HTML and plain-text parts, deflated + base64 ([`CompressedText`](../../backend/app/Casts/CompressedText.php) cast). A part over 2 MB raw isn't kept (none of ours comes close) |
| `attachments` | `[{name, type, size}]` only — the files aren't kept; quotation / invoice PDFs rebuild exactly from their (frozen) records |
| `redacted` | A one-time sign-in link was scrubbed before saving |

- **One-time sign-in links never reach the database.** [`EmailBodyRedactor`](../../backend/app/Services/Mail/EmailBodyRedactor.php) replaces every `token` query parameter with `token=removed` in both parts before saving — the set-up and reset links from `AccessLinks` (team, partner, founder), and any future link of that shape. The recipient's own email is untouched. This keeps the Phase 2 rule that nobody at Axel Nova can see or use a teammate's link. Client document links (`/documents/{token}/pdf`) and feedback links (`/feedback/{token}`) carry path tokens the admin already shows, and are kept.
- **Saving never blocks a send.** A failure to save the content is reported, and the log row still stands.
- **Reading it:** `GET /api/v1/admin/emails/{id}/content` (founder-only) → `{id, html, text, attachments, redacted}`; 404 with a plain message for an email sent before capture. The admin shows it in `AdminEmailPreview` ([ADMIN-COMPONENTS.md](../frontend/ADMIN-COMPONENTS.md)) — a **sandboxed iframe** (`sandbox="allow-popups allow-popups-to-escape-sandbox"`: no scripts, an opaque origin that can't reach the admin's session, links open in a new tab), a plain-text tab, the attachment list and the "link removed" note. Never render saved email HTML any other way (`v-html` would run it with the admin's privileges).
- **Kept forever**, like the log. No cleanup job yet; add one to `routes/console.php` if retention ever needs a limit.
- Outgoing only — incoming mail stays in the Hostinger mailboxes.

## Resend webhook

`POST /api/v1/webhooks/resend` ([`ResendWebhookController`](../../backend/app/Http/Controllers/Api/V1/Webhooks/ResendWebhookController.php)), own throttle group (600/min).

- **Signature:** Svix — HMAC-SHA256 of `{svix-id}.{svix-timestamp}.{raw body}` with the base64 key after `whsec_` (`RESEND_WEBHOOK_SECRET`); timestamps older than 5 minutes are rejected (401).
- **Matching** ([`ResendEventMatcher`](../../backend/app/Services/Mail/ResendEventMatcher.php)): `data.message_id` → `data.email_id` → same recipient + subject sent within 10 minutes.
- **Events:** `email.delivery_delayed` → delayed · `email.delivered` → delivered · `email.bounced` / `email.suppressed` → bounced · `email.failed` → failed · `email.complained` → complained · `email.sent` → no change. Opens and clicks are not tracked.
- Unknown emails and untracked event types return 200 and change nothing (a 4xx makes Resend retry forever).
- **Which matching step works in production is recorded here after go-live** — see [DEPLOY.md](./DEPLOY.md#email-resend).

## Delivery alerts

[`DeliveryAlerts`](../../backend/app/Services/Mail/DeliveryAlerts.php): when a row whose audience isn't `admin` becomes `bounced`, `complained` or `failed`, the owner gets `system.delivery_alert` once (`alerted_at` is claimed atomically). The alert is admin-audience itself, so it can never alert again.

## Admin history panel

`GET /api/v1/admin/emails?related_type=invoice&related_id=12` or `?email=client@…` (founder-only, newest first, 25 a page) feeds `AdminEmailHistory` ([ADMIN-COMPONENTS.md](../frontend/ADMIN-COMPONENTS.md)) — a compact summary card in the right sidebar (latest 3 + a "View all" dialog), placed on the quotation, invoice, inquiry, feedback and team-user pages (by record) and the client and referral pages (by address). `meta.problems` counts bounced / spam / failed sends across every page so the card can warn about an old failure. "View in Resend" opens `https://resend.com/emails/{provider_id}` — only for a Resend-routed email younger than Resend's retention (`services.resend.retention_days`, `RESEND_RETENTION_DAYS`, default 30); after that the link would 404, so the resource sends `resend_url: null`.

## Emails page (`/admin/emails`)

Every email the dashboard has sent, from the first one (Workspace › Emails, founder-only). The same endpoint with **no record or address**: newest first, 25 a page, narrowed by

| Param | Values |
|---|---|
| `status` | any status, or `problems` (bounced / spam / failed) |
| `route` | `resend` · `hostinger` |
| `audience` | `client` · `partner` · `team` · `admin` |
| `search` | recipient address, name or subject (LIKE wildcards matched literally) |

`meta.routes` (`{resend, hostinger}`) and `meta.problems` count everything matching the search and route / audience filters **before** the status filter, so the split stays put while you flip status pills. `meta.first_sent_at` is when the log begins. Each row carries `related: {type, id}` — the page links it to the record's admin page (`emailRelatedLink()` in `utils/emailStatus.ts`; a partner account or an email a delivery alert is about shows as text). Rows with `has_content` get a **View email** button (the same `AdminEmailPreview` as the record cards). The Resend / Hostinger split is also the quickest way to see that the failover is quietly carrying mail — Resend's own dashboard only counts what went through Resend.

## Credential links (Phase 2)

Nobody is emailed a password or passcode, and nobody at Axel Nova ever sees one. Every account email carries a **one-time link**, and the person chooses the secret on our page. Spec: [2026-10-12-email-phase-2-security-design.md](../superpowers/specs/2026-10-12-email-phase-2-security-design.md).

| Purpose | Lifetime | Sent when |
|---|---|---|
| **Set-up** | 72 hours | A teammate is created (`team.welcome`), a partner is approved (`partner.passcode`), or staff resend while the person hasn't chosen one yet |
| **Reset** | 60 minutes | "Forgot password / passcode" on `/team`, `/partners` or `/admin`, or staff "Send reset link" (`team.password_reset`, `partner.reset_confirm`, `admin.account_recovery`) |

- **Service** — [`AccessLinks`](../../backend/app/Services/Auth/AccessLinks.php): `issue()` mints a 64-character token, stores only its SHA-256 hash in `access_tokens`, deletes the account's earlier unused link of the same purpose and returns the page URL; `inspect()` accepts only an unused, unexpired link whose account can still sign in; `redeem()` claims the link atomically (a second submit loses), sets the secret, stamps `users.password_set_at`, kills the account's other unused links (a used welcome link can't overwrite a password set via "forgot") and deletes every Sanctum token — the account is signed out everywhere, except the founder's `mcp-connector` token (a machine credential, see [MCP-CONNECTOR.md](./MCP-CONNECTOR.md)). Deactivating a teammate also kills their unused links. Lifetimes live in `config/auth.php` → `access_links`.
- **Pages** — `/team/set-password`, `/partners/set-passcode`, `/admin/reset-password` (all `?token=…`) share [`AccessLinkForm`](../../frontend/app/components/shared/AccessLinkForm.vue), which calls `GET`/`POST /api/v1/auth/access-links/{token}`. Unknown, expired and used links all get the same 410 and a "Get a new link" button. Minimum length: 12 for passwords, 10 for partner passcodes.
- **Nothing changes until the link is used.** Requesting a reset never touches the current password/passcode, so nobody can lock someone out by typing their email. To lock a teammate out *now*, deactivate them on `/admin/users`.
- **Forgot endpoints never reveal an account** — one generic message whether or not the email matches. Each address gets at most **3 links an hour per surface** (`AccessLinks::allowForgotRequest`, case-insensitive, counted even for unknown addresses), on top of the per-IP login throttle — so nobody can flood an inbox or keep someone's link stale; extra requests get the same answer and send nothing. `/admin/forgot` only ever emails a founder account (`User::COCKPIT_ROLES`), and an admin-surface link stops working if its account is no longer a founder.
- **Owner heads-ups** come **after** a reset link is used ([`OwnerHeadsUps`](../../backend/app/Services/Mail/OwnerHeadsUps.php)): `team.reset_alert` / `partner.reset_alert`. A first set-up and the founder's own recovery send none.
- **Staff screens** — `/admin/users` and `/admin/referrals` show "Resend set-up link" while set-up is pending (`setup_pending` / `has_passcode`), otherwise "Send reset link". The button only sends an email.
- **Existing secrets keep working.** Accounts created before Phase 2 were backfilled with `password_set_at = created_at`; older 8-digit partner passcodes still sign in (the partner login is now a free-form field).

## Scheduler

One `scheduler` container (`php artisan schedule:work`) in every compose file — never more than one, or tasks run twice. Tasks live in [`routes/console.php`](../../backend/routes/console.php), all `withoutOverlapping()`, in app time (Asia/Kuala_Lumpur):

| Command | When | What |
|---|---|---|
| `quotations:expire-overdue` | hourly | Expire sent quotations past validity (the admin list's lazy expiry stays as a safety net) |
| `search-console:sync` | daily 06:00 | Copy Google Search Console into `search_console_stats`, re-pulling the last 5 days ([ANALYTICS.md](./ANALYTICS.md)); a no-op until it's connected |

## Commands

- `php artisan mail:preview {type|--all} [--to=] [--pause=1200]` — send templates with sample data to the configured mailer (Mailtrap in dev) for visual review. The pause respects Mailtrap free's ~1 email/second.
- `php artisan mail:test {address}` — send one test email and print its log row (route, Message-ID, Resend id).

## Adding a new email

1. Add the type to `EmailCatalog::define()` — label, audience, view, subject closure.
2. Build the template in `resources/views/emails/{group}/{name}.blade.php` from the blocks, inside the layout that matches the audience.
3. Add sample data to `EmailSamples` (`mail:preview` and the catalog tests use it).
4. Create the mailable: extend `KitMailable`, implement `emailType()`, `relatedProperty()` (the public property holding the record) and `viewData()`; `implements ShouldQueue`.
5. Send it with `Mail::to(...)->send(...)` — logging, alerts and the history panel follow automatically. If you send from inside your own job, give the job a `failed()` hook that calls `EmailLogger::recordFailure()`.
6. Tests: the catalog/coverage tests fail until steps 1–4 are consistent.
