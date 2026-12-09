// The admin dashboard's data shapes and the small sums behind its cards.
// Pure TypeScript (unit-tested in dashboard.test.ts).

/** GET /api/v1/admin/dashboard/counts */
export interface DashboardCounts {
  quotations_total: number
  quotations_draft: number
  quotations_sent: number
  quotations_conversion_pct: number | null
  quotations_revised: number
  referrals_active: number
  orders_total: number
  orders_active: number
  inquiries_new: number
  collab_enquiries_new: number
  views_7d: number
  invoices_open: number
  invoices_open_myr: number
  invoices_overdue: number
  invoices_overdue_myr: number
  deferred_balance_myr: number
}

/** GET /api/v1/admin/orders/stats — every order except cancelled ones. */
export interface OrdersStats {
  revenue: number
  collected: number
  pending: number
  active_count: number
}

export type NextGroup = 'money' | 'sales' | 'other'
export type NextTone = 'danger' | 'warning' | 'info'

/** One "What's next" item — GET /api/v1/admin/dashboard/next */
export interface NextItem {
  key: string
  group: NextGroup
  tone: NextTone
  kind: string
  title: string
  detail: string
  amount_myr: number | null
  date: string | null
  url: string
}

export interface NextResponse {
  items: NextItem[]
  counts: Record<'all' | NextGroup, number>
}

export interface MoneySegment {
  key: 'collected' | 'invoiced' | 'deferred' | 'unbilled'
  label: string
  amount: number
  /** CSS colour for the swatch / bar; null = the bar's empty track. */
  color: string | null
  to: string
}

/**
 * How the contracted total splits, in the order money moves: collected →
 * waiting on issued invoices → deferred (paid off over time) → not yet billed.
 * "Not yet billed" is what's left of the outstanding balance once the open
 * invoices and the deferred balance are taken out, never below zero.
 */
export function moneySplit(stats: OrdersStats, counts: DashboardCounts): { total: number, segments: MoneySegment[] } {
  const collected = Math.max(0, Number(stats.collected) || 0)
  const invoiced = Math.max(0, Number(counts.invoices_open_myr) || 0)
  const deferred = Math.max(0, Number(counts.deferred_balance_myr) || 0)
  const unbilled = Math.max(0, (Number(stats.pending) || 0) - invoiced - deferred)

  return {
    total: Math.max(0, Number(stats.revenue) || 0),
    segments: [
      { key: 'collected', label: 'Collected', amount: collected, color: 'var(--chart-primary)', to: '/admin/payments' },
      { key: 'invoiced', label: 'Waiting on invoices', amount: invoiced, color: 'var(--chart-primary-tint)', to: '/admin/invoices?status=issued' },
      { key: 'deferred', label: 'Deferred balance', amount: deferred, color: 'var(--chart-secondary)', to: '/admin/orders' },
      { key: 'unbilled', label: 'Not yet billed', amount: unbilled, color: null, to: '/admin/orders' },
    ],
  }
}

export interface MoneyHeadline {
  contracted: number
  collected: number
  /** Contracted but not yet collected (billed or not). */
  outstanding: number
  overdueCount: number
  overdueMyr: number
}

/** The dashboard's money strip: the three figures, plus what is overdue. */
export function moneyHeadline(stats: OrdersStats, counts: DashboardCounts): MoneyHeadline {
  const n = (v: unknown) => Math.max(0, Number(v) || 0)
  return {
    contracted: n(stats.revenue),
    collected: n(stats.collected),
    outstanding: n(stats.pending),
    overdueCount: n(counts.invoices_overdue),
    overdueMyr: n(counts.invoices_overdue_myr),
  }
}

/**
 * Which of `count` equal-width bars sits under a point `x` px from the strip's
 * left edge (`width` px wide) — clamped to the ends, so a finger dragged past
 * either edge keeps reading the first or last day. -1 when there is no bar.
 */
export function barIndexAt(x: number, width: number, count: number): number {
  if (count < 1 || !(width > 0)) return -1
  return Math.min(count - 1, Math.max(0, Math.floor((x / width) * count)))
}

/** A segment's share of the bar, in percent (0 when there is nothing to split). */
export function segmentShare(amount: number, segments: MoneySegment[]): number {
  const sum = segments.reduce((s, seg) => s + seg.amount, 0)
  return sum > 0 ? (amount / sum) * 100 : 0
}

/** The items on one page of a list paged `size` at a time (page is 1-based). */
export function pageOf<T>(items: T[], page: number, size: number): T[] {
  return items.slice((page - 1) * size, page * size)
}

export function pageCount(total: number, size: number): number {
  return Math.max(1, Math.ceil(total / size))
}

const KIND_ICONS: Record<string, string> = {
  'Overdue invoice': 'i-lucide-receipt-text',
  'Invoice due': 'i-lucide-receipt-text',
  'Deferred balance': 'i-lucide-hourglass',
  'New inquiry': 'i-lucide-inbox',
  'Collaboration lead': 'i-lucide-combine',
  'Quote awaiting reply': 'i-lucide-file-clock',
  'Draft quotation': 'i-lucide-file-pen',
  'Delivery late': 'i-lucide-package-x',
  'Delivery due': 'i-lucide-package-check',
  'Email problem': 'i-lucide-mail-warning',
  'Feedback to review': 'i-lucide-message-circle-heart',
}

export function nextIcon(kind: string): string {
  return KIND_ICONS[kind] ?? 'i-lucide-circle-dot'
}
