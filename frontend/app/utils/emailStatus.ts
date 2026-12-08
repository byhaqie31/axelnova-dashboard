// Email history panel helpers — the shape of GET /api/v1/admin/emails rows and
// how each status shows. Pure TypeScript (unit-tested in emailStatus.test.ts).

export type EmailStatus = 'sent' | 'delayed' | 'delivered' | 'bounced' | 'complained' | 'failed'

export interface EmailLogRow {
  id: number
  type: string
  type_label: string
  audience: 'client' | 'partner' | 'team' | 'admin'
  to_email: string
  to_name: string | null
  subject: string | null
  status: EmailStatus
  status_label: string
  status_detail: string | null
  route: string | null
  triggered_by: { id: number, name: string } | null
  sent_at: string | null
  status_changed_at: string | null
  created_at: string | null
  /** Its content was saved (sent once capture went live) — GET /api/v1/admin/emails/{id}/content. */
  has_content: boolean
  /** The record the email is about (EmailLog::RELATED alias + id); null when it has none. */
  related: { type: string, id: number } | null
  /** Null for the Hostinger route, and once Resend has dropped the email (30 days). */
  resend_url: string | null
}

// AdminStatusPill keys. "delivered" already means an order was handed over
// (purple), so a delivered EMAIL gets its own green key.
const PILL_KEYS: Record<EmailStatus, string> = {
  sent: 'sent',
  delayed: 'delayed',
  delivered: 'email_delivered',
  bounced: 'bounced',
  complained: 'complained',
  failed: 'failed',
}

export function emailPillKey(status: string): string {
  return PILL_KEYS[status as EmailStatus] ?? 'sent'
}

export function isEmailProblem(status: string): boolean {
  return status === 'bounced' || status === 'complained' || status === 'failed'
}

/** Who caused the send — a person, or the system (a public form, the scheduler). */
export function triggeredByLabel(triggeredBy: EmailLogRow['triggered_by']): string {
  return triggeredBy ? `by ${triggeredBy.name}` : 'Automatic'
}

/** Only the backup route is worth calling out — Resend is the norm. */
export function emailRouteNote(route: string | null): string | null {
  return route === 'hostinger' ? 'via Hostinger backup' : null
}

/** "11 Oct 2026, 8:46 am" — the emails' own date format, in Malaysia time. */
export function formatEmailTime(iso: string | null): string {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return '—'

  const parts = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Kuala_Lumpur',
    day: 'numeric', month: 'short', year: 'numeric',
    hour: 'numeric', minute: '2-digit', hour12: true,
  }).formatToParts(d)
  const get = (type: Intl.DateTimeFormatPartTypes) => parts.find(p => p.type === type)?.value ?? ''

  return `${get('day')} ${get('month')} ${get('year')}, ${get('hour')}:${get('minute')} ${get('dayPeriod').toLowerCase()}`
}

/** GET /api/v1/admin/emails/{id}/content — what the email said, as it left. */
export interface EmailContent {
  id: number
  html: string | null
  text: string | null
  attachments: { name: string, type: string, size: number }[]
  /** A one-time sign-in link was removed before saving. */
  redacted: boolean
}

/**
 * The saved HTML, ready for a sandboxed iframe's srcdoc: a <base> makes every
 * link open in a new tab instead of inside the frame.
 */
export function emailPreviewDoc(html: string): string {
  const base = '<base target="_blank">'
  return /<head[^>]*>/i.test(html) ? html.replace(/<head[^>]*>/i, m => m + base) : base + html
}

/** "182 KB" — an attachment's size. */
export function formatFileSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

// Records with an admin page of their own. The rest (a partner account, an
// email a delivery alert is about) show as plain text.
const RELATED_ROUTES: Record<string, string> = {
  quotation: '/admin/quotations',
  order: '/admin/orders',
  invoice: '/admin/invoices',
  payment: '/admin/payments',
  inquiry: '/admin/inquiries',
  feedback: '/admin/feedback',
  referral: '/admin/referrals',
  user: '/admin/users',
}

const RELATED_LABELS: Record<string, string> = {
  quotation: 'Quotation',
  order: 'Order',
  invoice: 'Invoice',
  payment: 'Payment',
  inquiry: 'Inquiry',
  feedback: 'Feedback',
  referral: 'Referral',
  user: 'Teammate',
  external_account: 'Partner account',
  email_log: 'Email',
}

/** "Invoice #14" — what the email was about. */
export function emailRelatedLabel(related: EmailLogRow['related']): string | null {
  if (!related) return null
  const name = RELATED_LABELS[related.type] ?? related.type.replace(/_/g, ' ')
  return `${name} #${related.id}`
}

/** The admin page for that record, or null when it has none. */
export function emailRelatedLink(related: EmailLogRow['related']): string | null {
  if (!related) return null
  const base = RELATED_ROUTES[related.type]
  return base ? `${base}/${related.id}` : null
}

/** "Resend" / "Hostinger backup" — the route column; null for a send that never left. */
export function emailRouteLabel(route: string | null): string | null {
  if (route === 'resend') return 'Resend'
  if (route === 'hostinger') return 'Hostinger backup'
  return route
}
