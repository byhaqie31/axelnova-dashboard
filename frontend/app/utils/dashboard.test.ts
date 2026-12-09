// Dashboard sums (app/utils/dashboard.ts) — pure, no Nuxt runtime.
import { describe, expect, it } from 'vitest'
import { barIndexAt, moneyHeadline, moneySplit, nextIcon, pageCount, pageOf, segmentShare, type DashboardCounts, type OrdersStats } from './dashboard'

const counts = (over: Partial<DashboardCounts> = {}): DashboardCounts => ({
  quotations_total: 0, quotations_draft: 0, quotations_sent: 0, quotations_conversion_pct: null,
  quotations_revised: 0, referrals_active: 0, orders_total: 0, orders_active: 0,
  inquiries_new: 0, collab_enquiries_new: 0, views_7d: 0,
  invoices_open: 0, invoices_open_myr: 0, invoices_overdue: 0, invoices_overdue_myr: 0,
  deferred_balance_myr: 0,
  ...over,
})
const stats = (over: Partial<OrdersStats> = {}): OrdersStats => ({ revenue: 0, collected: 0, pending: 0, active_count: 0, ...over })

describe('moneySplit', () => {
  it('splits the contracted total in the order money moves', () => {
    // The YooLead sample: RM 10,000, RM 4,300 paid, RM 5,700 deferred, nothing invoiced.
    const { total, segments } = moneySplit(stats({ revenue: 10000, collected: 4300, pending: 5700 }), counts({ deferred_balance_myr: 5700 }))

    expect(total).toBe(10000)
    expect(segments.map(s => [s.key, s.amount])).toEqual([
      ['collected', 4300], ['invoiced', 0], ['deferred', 5700], ['unbilled', 0],
    ])
  })

  it('takes open invoices and the deferred balance out of what is not yet billed', () => {
    const { segments } = moneySplit(stats({ revenue: 20000, collected: 5000, pending: 15000 }), counts({ invoices_open_myr: 3000, deferred_balance_myr: 2000 }))

    expect(segments.find(s => s.key === 'unbilled')?.amount).toBe(10000)
  })

  it('never shows a negative remainder', () => {
    // A care-plan invoice can sit outside the contracted total.
    const { segments } = moneySplit(stats({ revenue: 1000, collected: 900, pending: 100 }), counts({ invoices_open_myr: 250 }))

    expect(segments.find(s => s.key === 'unbilled')?.amount).toBe(0)
  })

  it('leaves the not-yet-billed part as the empty track', () => {
    const { segments } = moneySplit(stats(), counts())

    expect(segments.find(s => s.key === 'unbilled')?.color).toBeNull()
    expect(segments.find(s => s.key === 'collected')?.color).toBe('var(--chart-primary)')
  })
})

describe('moneyHeadline', () => {
  it('reads contracted, collected and outstanding off the order stats, overdue off the counts', () => {
    const head = moneyHeadline(
      stats({ revenue: 20000, collected: 5000, pending: 15000 }),
      counts({ invoices_overdue: 2, invoices_overdue_myr: 3500 }),
    )

    expect(head).toEqual({ contracted: 20000, collected: 5000, outstanding: 15000, overdueCount: 2, overdueMyr: 3500 })
  })

  it('treats missing or negative figures as zero', () => {
    const head = moneyHeadline(stats({ revenue: Number.NaN, pending: -50 }), counts())

    expect(head.contracted).toBe(0)
    expect(head.outstanding).toBe(0)
  })
})

describe('barIndexAt', () => {
  it('maps a point across the strip to the bar under it', () => {
    // 7 bars over 700px: each 100px wide.
    expect(barIndexAt(0, 700, 7)).toBe(0)
    expect(barIndexAt(99, 700, 7)).toBe(0)
    expect(barIndexAt(100, 700, 7)).toBe(1)
    expect(barIndexAt(650, 700, 7)).toBe(6)
  })

  it('keeps reading the end bars when the finger runs past either edge', () => {
    expect(barIndexAt(-40, 700, 7)).toBe(0)
    expect(barIndexAt(900, 700, 7)).toBe(6)
    expect(barIndexAt(700, 700, 7)).toBe(6)
  })

  it('has no bar to point at when the strip is empty or not laid out', () => {
    expect(barIndexAt(10, 700, 0)).toBe(-1)
    expect(barIndexAt(10, 0, 7)).toBe(-1)
  })
})

describe('segmentShare', () => {
  it('is a percentage of the parts, and 0 when there is nothing', () => {
    const { segments } = moneySplit(stats({ revenue: 400, collected: 100, pending: 300 }), counts())

    expect(segmentShare(100, segments)).toBe(25)
    expect(segmentShare(0, moneySplit(stats(), counts()).segments)).toBe(0)
  })
})

describe('pageOf / pageCount', () => {
  it('pages a list four at a time', () => {
    const items = [1, 2, 3, 4, 5, 6, 7, 8, 9]

    expect(pageOf(items, 1, 4)).toEqual([1, 2, 3, 4])
    expect(pageOf(items, 3, 4)).toEqual([9])
    expect(pageCount(9, 4)).toBe(3)
    expect(pageCount(0, 4)).toBe(1)
  })
})

describe('nextIcon', () => {
  it('has an icon per kind and a fallback', () => {
    expect(nextIcon('Overdue invoice')).toBe('i-lucide-receipt-text')
    expect(nextIcon('Something new')).toBe('i-lucide-circle-dot')
  })
})
