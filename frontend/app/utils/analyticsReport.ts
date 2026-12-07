// The monthly analytics report's shapes (GET /api/v1/admin/analytics/report,
// /history, /search) and the small formatting it needs. Pure TypeScript
// (unit-tested in analyticsReport.test.ts).

export interface MonthSummary {
  views: number
  visitors: number
  visits: number
  pages_per_visit: number
  avg_visit_seconds: number
}

export interface SearchSummary {
  configured: boolean
  clicks: number
  impressions: number
  ctr: number
  position: number | null
}

export interface LabelCount { label: string, visits: number }

export interface SearchStatus {
  configured: boolean
  last_synced_at: string | null
  latest_date: string | null
  last_error: { message: string, at: string } | null
}

export interface MonthReport {
  month: string
  label: string
  partial: boolean
  summary: MonthSummary
  previous: MonthSummary
  search: SearchSummary & { previous: SearchSummary }
  days: { date: string, views: number, visitors: number, visits: number }[]
  weekdays: { label: string, views: number, average: number }[]
  hours: { hour: number, views: number }[]
  pages: { path: string, views: number, entries: number, exits: number }[]
  sources: {
    groups: { key: string, label: string, visits: number }[]
    sites: { host: string, group: string, visits: number }[]
  }
  devices: LabelCount[]
  browsers: LabelCount[]
  systems: LabelCount[]
  countries: { since: string | null, rows: { code: string, label: string, visits: number }[], unknown: number }
  durations: LabelCount[]
  liked_projects: { id: number, name: string, likes: number }[]
  months: { month: string, label: string }[]
  search_status: SearchStatus
}

export interface HistoryMonth {
  month: string
  label: string
  views: number
  visitors: number
  visits: number
  clicks: number
  impressions: number
}

export interface SearchRow {
  key: string
  label: string
  clicks: number
  impressions: number
  ctr: number
  position: number | null
}

export interface SearchPage {
  rows: SearchRow[]
  total: number
  page: number
  per_page: number
  last_page: number
  status: SearchStatus
}

/** One bar of AdminAnalyticsBarChart. */
export interface BarPoint {
  /** The short label under the bar. */
  label: string
  value: number
  /** The readout when this bar is active; defaults to "label · value". */
  detail?: string
}

/** One row of AdminAnalyticsMeterList. */
export interface MeterRow {
  label: string
  value: number
  hint?: string
}

/** "45 s", "1m 40s", "1h 5m" — a visit length. */
export function formatDuration(seconds: number): string {
  const s = Math.max(0, Math.round(seconds))
  if (s < 60) return `${s} s`
  if (s < 3600) {
    const m = Math.floor(s / 60)
    const rest = s % 60
    return rest ? `${m}m ${rest}s` : `${m} min`
  }
  const h = Math.floor(s / 3600)
  const m = Math.floor((s % 3600) / 60)
  return m ? `${h}h ${m}m` : `${h} h`
}

export interface Change {
  /** Rounded percent change, or null when there is nothing to compare with. */
  pct: number | null
  /** Whether the change is good news — for a position, lower is better. */
  good: boolean | null
}

/** Month-over-month change. `lowerIsBetter` for Google's average position. */
export function change(current: number | null, previous: number | null, lowerIsBetter = false): Change {
  if (current === null || previous === null || previous === 0) return { pct: null, good: null }
  const pct = Math.round(((current - previous) / previous) * 100)
  if (pct === 0) return { pct: 0, good: null }
  return { pct, good: lowerIsBetter ? pct < 0 : pct > 0 }
}

/** Which bar labels to print so they never crowd: every nth, always the last. */
export function labelEvery(count: number, room: number): number {
  return Math.max(1, Math.ceil(count / Math.max(1, room)))
}

/** "12 Dec" from "2026-12-12". */
export function shortDay(date: string): string {
  return new Date(`${date}T00:00:00`).toLocaleDateString('en-MY', { day: 'numeric', month: 'short' })
}
