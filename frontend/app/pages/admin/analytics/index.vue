<script setup lang="ts">
// Analytics — a month at a time, in the AWStats shape (docs/global/ANALYTICS.md).
// Our own visit counter, split into visits (30 quiet minutes end one), beside
// Google Search Console's figures, which a nightly job copies into our database.
// ?month=2026-11 opens that month; the default is this month so far.
import { pageLabel } from '~/utils/pageLabel'
import {
  change,
  formatDuration,
  type BarPoint,
  type Change,
  type HistoryMonth,
  type MeterRow,
  type MonthReport,
} from '~/utils/analyticsReport'

definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

const { apiFetch } = useAdminAuth()
const route = useRoute()
const router = useRouter()

const month = ref(typeof route.query.month === 'string' && /^\d{4}-\d{2}$/.test(route.query.month) ? route.query.month : '')
const report = ref<MonthReport | null>(null)
const history = ref<HistoryMonth[]>([])
const loading = ref(true)
const error = ref('')

async function loadReport() {
  loading.value = true
  error.value = ''
  try {
    report.value = await apiFetch<MonthReport>('/api/v1/admin/analytics/report', { query: month.value ? { month: month.value } : {} })
    if (!month.value) month.value = report.value.month
  }
  catch {
    error.value = 'Failed to load analytics. Check your session.'
  }
  finally {
    loading.value = false
  }
}

async function loadHistory() {
  try {
    history.value = (await apiFetch<{ months: HistoryMonth[] }>('/api/v1/admin/analytics/history')).months
  }
  catch { /* the chart just stays empty */ }
}

onMounted(() => {
  loadReport()
  loadHistory()
})

watch(month, (m, old) => {
  if (!old || m === report.value?.month) return
  router.replace({ query: { ...route.query, month: m } })
  loadReport()
})

// ── Month switcher ─────────────────────────────────────────────────────────
const monthItems = computed(() => (report.value?.months ?? []).map((m, i) => ({
  value: m.month,
  label: i === 0 ? `${m.label} (so far)` : m.label,
})))
const monthIndex = computed(() => monthItems.value.findIndex(m => m.value === month.value))
// The list is newest first: "older" is further down it.
function step(by: 1 | -1) {
  const next = monthItems.value[monthIndex.value + by]
  if (next) month.value = next.value
}

// ── Summary ────────────────────────────────────────────────────────────────
interface Stat { label: string, value: string, change: Change, hint?: string }

const stats = computed<Stat[]>(() => {
  const r = report.value
  if (!r) return []
  const s = r.summary
  const p = r.previous
  const g = r.search
  const google = g.configured || g.impressions > 0
  return [
    { label: 'Visitors', value: s.visitors.toLocaleString(), change: change(s.visitors, p.visitors) },
    { label: 'Visits', value: s.visits.toLocaleString(), change: change(s.visits, p.visits) },
    { label: 'Page views', value: s.views.toLocaleString(), change: change(s.views, p.views) },
    { label: 'Pages per visit', value: String(s.pages_per_visit), change: change(s.pages_per_visit, p.pages_per_visit) },
    { label: 'Average visit', value: formatDuration(s.avg_visit_seconds), change: change(s.avg_visit_seconds, p.avg_visit_seconds) },
    { label: 'Google clicks', value: google ? g.clicks.toLocaleString() : '—', change: change(g.clicks, g.previous.clicks), hint: google ? undefined : 'Not connected' },
    { label: 'Google impressions', value: google ? g.impressions.toLocaleString() : '—', change: change(g.impressions, g.previous.impressions), hint: google ? `${g.ctr}% clicked` : 'Not connected' },
    { label: 'Average position', value: g.position === null ? '—' : String(g.position), change: change(g.position, g.previous.position, true), hint: google ? 'Lower is better' : 'Not connected' },
  ]
})

// ── Charts ─────────────────────────────────────────────────────────────────
const historyPoints = computed<BarPoint[]>(() => history.value.map(h => ({
  label: h.label.slice(0, 3),
  value: h.views,
  detail: `${h.label} · ${h.views.toLocaleString()} views · ${h.visitors.toLocaleString()} visitors · ${h.visits.toLocaleString()} visits${h.impressions ? ` · ${h.clicks.toLocaleString()} Google clicks` : ''}`,
})))
const historyCurrent = computed(() => {
  const i = history.value.findIndex(h => h.month === report.value?.month)
  return i < 0 ? null : i
})
function openHistory(i: number) {
  const h = history.value[i]
  if (h) month.value = h.month
}

const dayPoints = computed<BarPoint[]>(() => (report.value?.days ?? []).map((d) => {
  const date = new Date(`${d.date}T00:00:00`)
  return {
    label: String(date.getDate()),
    value: d.views,
    detail: `${date.toLocaleDateString('en-MY', { weekday: 'short', day: 'numeric', month: 'short' })} · ${d.views} views · ${d.visitors} visitors · ${d.visits} visits`,
  }
}))
const weekdayPoints = computed<BarPoint[]>(() => (report.value?.weekdays ?? []).map(w => ({
  label: w.label,
  value: w.average,
  detail: `${w.label} · ${w.average} views on average (${w.views} in all)`,
})))
const hourPoints = computed<BarPoint[]>(() => (report.value?.hours ?? []).map(h => ({
  label: String(h.hour),
  value: h.views,
  detail: `${String(h.hour).padStart(2, '0')}:00–${String(h.hour).padStart(2, '0')}:59 · ${h.views} views`,
})))

// ── Lists ──────────────────────────────────────────────────────────────────
const rows = (list: { label: string, visits: number }[] | undefined): MeterRow[] => (list ?? []).map(r => ({ label: r.label, value: r.visits }))
const GROUP_LABEL: Record<string, string> = { search: 'search', ai: 'AI', social: 'social', other: 'site' }
const sourceRows = computed<MeterRow[]>(() => (report.value?.sources.groups ?? []).map(g => ({ label: g.label, value: g.visits })))
const siteRows = computed<MeterRow[]>(() => (report.value?.sources.sites ?? []).map(s => ({ label: s.host, value: s.visits, hint: GROUP_LABEL[s.group] })))
const countryRows = computed<MeterRow[]>(() => (report.value?.countries.rows ?? []).map(c => ({ label: c.label, value: c.visits })))

const empty = computed(() => (report.value?.summary.views ?? 0) === 0)
</script>

<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">
    <!-- Header + month switcher -->
    <div class="flex items-end justify-between flex-wrap gap-4 mb-6 md:mb-8">
      <div>
        <h1 class="text-[24px] md:text-[28px] font-bold tracking-tight" style="color: var(--color-text);">Analytics</h1>
        <p class="text-[14px] mt-1" style="color: var(--color-text-secondary);">Your website month by month: visits from our own counter, searches from Google.</p>
      </div>
      <div class="flex items-center gap-1 max-sm:w-full">
        <button type="button" class="an-step" aria-label="Older month" :disabled="monthIndex >= monthItems.length - 1" @click="step(1)">
          <UIcon name="i-lucide-chevron-left" class="size-4" />
        </button>
        <AdminSelect :model-value="month" :items="monthItems" placeholder="Month" class="min-w-52 max-sm:flex-1" @update:model-value="v => (month = String(v))" />
        <button type="button" class="an-step" aria-label="Newer month" :disabled="monthIndex <= 0" @click="step(-1)">
          <UIcon name="i-lucide-chevron-right" class="size-4" />
        </button>
      </div>
    </div>

    <p v-if="error" class="mb-6 text-[13px]" style="color: var(--color-danger);">{{ error }}</p>
    <div v-if="loading && !report" class="text-center py-16" style="color: var(--color-text-secondary);">Loading analytics…</div>

    <div v-else-if="report" class="grid gap-4" :class="{ 'opacity-60 pointer-events-none': loading }">
      <!-- Summary -->
      <section class="dash-card p-5 md:p-6" aria-labelledby="summary-title">
        <h2 id="summary-title" class="text-[17px] font-semibold tracking-tight mb-4" style="color: var(--color-text);">
          {{ report.label }}<span v-if="report.partial" class="text-[13px] font-normal ml-1.5" style="color: var(--color-text-secondary);">so far</span>
        </h2>
        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-x-6 gap-y-5">
          <div v-for="s in stats" :key="s.label" class="min-w-0">
            <dt class="text-[12px]" style="color: var(--color-text-secondary);">{{ s.label }}</dt>
            <dd class="flex items-baseline gap-2 mt-0.5">
              <span class="text-[22px] font-bold tracking-tight tabular-nums" style="color: var(--color-text);">{{ s.value }}</span>
              <span
                v-if="s.change.pct !== null && s.change.pct !== 0"
                class="inline-flex items-center text-[11px] font-semibold tabular-nums"
                :style="{ color: s.change.good ? 'var(--color-success)' : 'var(--color-danger)' }"
                title="Compared with the month before">
                <UIcon :name="s.change.pct > 0 ? 'i-lucide-arrow-up' : 'i-lucide-arrow-down'" class="size-3" />{{ Math.abs(s.change.pct) }}%
              </span>
            </dd>
            <p v-if="s.hint" class="text-[11px] mt-0.5" style="color: var(--color-text-tertiary);">{{ s.hint }}</p>
          </div>
        </dl>
        <p class="text-[11px] mt-4" style="color: var(--color-text-tertiary);">Arrows compare with the month before. A visit ends after 30 minutes with no page opened.</p>
      </section>

      <!-- Monthly history -->
      <section v-if="history.length" class="dash-card p-5 md:p-6" aria-labelledby="history-title">
        <div class="flex items-baseline justify-between gap-3 mb-1">
          <h2 id="history-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Monthly history</h2>
          <span class="text-[12px]" style="color: var(--color-text-secondary);">Page views · click a month to open it</span>
        </div>
        <AdminAnalyticsBarChart :points="historyPoints" title="Page views per month, last 12 months" :current="historyCurrent" :label-room="12" selectable @select="openHistory" />
        <div class="overflow-x-auto mt-4 -mx-1">
          <table class="w-full text-[12px] text-right tabular-nums">
            <thead>
              <tr style="color: var(--color-text-tertiary);">
                <th class="px-1 pb-1.5 text-left font-semibold uppercase tracking-wider text-[11px]">Month</th>
                <th v-for="h in ['Visitors', 'Visits', 'Page views', 'Google clicks', 'Impressions']" :key="h" class="px-1 pb-1.5 font-semibold uppercase tracking-wider text-[11px]">{{ h }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="h in [...history].reverse()" :key="h.month"
                class="border-t cursor-pointer transition-colors hover:bg-(--color-bg-secondary)"
                :style="{ borderColor: 'var(--color-border)', color: h.month === report.month ? 'var(--color-text)' : 'var(--color-text-secondary)', fontWeight: h.month === report.month ? 600 : 400 }"
                @click="month = h.month">
                <td class="px-1 py-1.5 text-left">{{ h.label }}</td>
                <td class="px-1 py-1.5">{{ h.visitors.toLocaleString() }}</td>
                <td class="px-1 py-1.5">{{ h.visits.toLocaleString() }}</td>
                <td class="px-1 py-1.5">{{ h.views.toLocaleString() }}</td>
                <td class="px-1 py-1.5">{{ h.impressions ? h.clicks.toLocaleString() : '—' }}</td>
                <td class="px-1 py-1.5">{{ h.impressions ? h.impressions.toLocaleString() : '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Days of month -->
      <section class="dash-card p-5 md:p-6" aria-labelledby="days-title">
        <div class="flex items-baseline justify-between gap-3 mb-1">
          <h2 id="days-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Days of the month</h2>
          <span class="text-[12px]" style="color: var(--color-text-secondary);">Page views a day · hover or tap for details</span>
        </div>
        <p v-if="empty" class="text-[13px] py-6 text-center" style="color: var(--color-text-tertiary);">No visits recorded this month.</p>
        <AdminAnalyticsBarChart v-else :points="dayPoints" title="Page views per day" :label-room="11" />
      </section>

      <!-- Weekdays + hours -->
      <div class="grid md:grid-cols-2 gap-4">
        <section class="dash-card p-5 md:p-6" aria-labelledby="week-title">
          <div class="flex items-baseline justify-between gap-3 mb-1">
            <h2 id="week-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Days of the week</h2>
            <span class="text-[12px]" style="color: var(--color-text-secondary);">Average page views</span>
          </div>
          <AdminAnalyticsBarChart :points="weekdayPoints" title="Average page views per weekday" :height="100" :label-room="7" />
        </section>
        <section class="dash-card p-5 md:p-6" aria-labelledby="hours-title">
          <div class="flex items-baseline justify-between gap-3 mb-1">
            <h2 id="hours-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Hours</h2>
            <span class="text-[12px]" style="color: var(--color-text-secondary);">Malaysia time</span>
          </div>
          <AdminAnalyticsBarChart :points="hourPoints" title="Page views per hour of the day" :height="100" :label-room="8" />
        </section>
      </div>

      <!-- Google -->
      <AdminAnalyticsSearchPanel :month="report.month" :status="report.search_status" />

      <!-- Pages + sources -->
      <div class="grid lg:grid-cols-2 gap-4">
        <section class="dash-card p-5 md:p-6" aria-labelledby="pages-title">
          <h2 id="pages-title" class="text-[17px] font-semibold tracking-tight mb-3" style="color: var(--color-text);">Pages</h2>
          <p v-if="!report.pages.length" class="text-[13px] py-2" style="color: var(--color-text-tertiary);">No pages opened this month.</p>
          <div v-else class="overflow-x-auto -mx-1">
            <table class="w-full text-[13px]">
              <thead>
                <tr style="color: var(--color-text-tertiary);">
                  <th class="px-1 pb-1.5 text-left font-semibold uppercase tracking-wider text-[11px]">Page</th>
                  <th class="px-1 pb-1.5 text-right font-semibold uppercase tracking-wider text-[11px]">Views</th>
                  <th class="px-1 pb-1.5 text-right font-semibold uppercase tracking-wider text-[11px]" title="Visits that started on this page">Entries</th>
                  <th class="px-1 pb-1.5 text-right font-semibold uppercase tracking-wider text-[11px]" title="Visits that ended on this page">Exits</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in report.pages" :key="p.path" class="border-t" :style="{ borderColor: 'var(--color-border)' }">
                  <td class="px-1 py-1.5 max-w-[260px]">
                    <span class="block truncate" style="color: var(--color-text);">{{ pageLabel(p.path) }}</span>
                    <span class="block text-[11px] truncate" style="color: var(--color-text-tertiary);">{{ p.path }}</span>
                  </td>
                  <td class="px-1 py-1.5 text-right tabular-nums font-semibold" style="color: var(--color-text);">{{ p.views.toLocaleString() }}</td>
                  <td class="px-1 py-1.5 text-right tabular-nums" style="color: var(--color-text-secondary);">{{ p.entries.toLocaleString() }}</td>
                  <td class="px-1 py-1.5 text-right tabular-nums" style="color: var(--color-text-secondary);">{{ p.exits.toLocaleString() }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>

        <section class="dash-card p-5 md:p-6" aria-labelledby="sources-title">
          <h2 id="sources-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Where visitors come from</h2>
          <p class="text-[12px] mt-0.5 mb-4" style="color: var(--color-text-secondary);">Counted once per visit.</p>
          <AdminAnalyticsMeterList :rows="sourceRows" unit="visits" empty="No visits this month." />
          <template v-if="siteRows.length">
            <h3 class="text-[13px] font-semibold mt-6 mb-3" style="color: var(--color-text);">By website</h3>
            <AdminAnalyticsMeterList :rows="siteRows" :limit="15" />
          </template>
        </section>
      </div>

      <!-- Tech + countries -->
      <div class="grid lg:grid-cols-2 gap-4">
        <section class="dash-card p-5 md:p-6" aria-labelledby="tech-title">
          <h2 id="tech-title" class="text-[17px] font-semibold tracking-tight mb-4" style="color: var(--color-text);">Devices, browsers and systems</h2>
          <div class="grid sm:grid-cols-3 gap-6">
            <div>
              <h3 class="text-[12px] font-semibold uppercase tracking-wider mb-3" style="color: var(--color-text-tertiary);">Devices</h3>
              <AdminAnalyticsMeterList :rows="rows(report.devices)" />
            </div>
            <div>
              <h3 class="text-[12px] font-semibold uppercase tracking-wider mb-3" style="color: var(--color-text-tertiary);">Browsers</h3>
              <AdminAnalyticsMeterList :rows="rows(report.browsers)" :limit="6" />
            </div>
            <div>
              <h3 class="text-[12px] font-semibold uppercase tracking-wider mb-3" style="color: var(--color-text-tertiary);">Systems</h3>
              <AdminAnalyticsMeterList :rows="rows(report.systems)" :limit="6" />
            </div>
          </div>
        </section>

        <section class="dash-card p-5 md:p-6" aria-labelledby="countries-title">
          <h2 id="countries-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Countries</h2>
          <p class="text-[12px] mt-0.5 mb-4" style="color: var(--color-text-secondary);">
            <template v-if="report.countries.since">Counted since {{ new Date(`${report.countries.since}T00:00:00`).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' }) }}</template>
            <template v-else>Counting starts with the next visit</template><template v-if="report.countries.unknown"> · {{ report.countries.unknown.toLocaleString() }} visits without a country</template>.
          </p>
          <AdminAnalyticsMeterList :rows="countryRows" unit="visits" empty="No countries recorded this month." />
        </section>
      </div>

      <!-- Visit length + liked projects -->
      <div class="grid lg:grid-cols-2 gap-4">
        <section class="dash-card p-5 md:p-6" aria-labelledby="length-title">
          <h2 id="length-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Visit length</h2>
          <p class="text-[12px] mt-0.5 mb-4" style="color: var(--color-text-secondary);">One-page visits count as 0 seconds: there's no second page to time them by.</p>
          <AdminAnalyticsMeterList :rows="rows(report.durations)" unit="visits" :limit="6" empty="No visits this month." />
        </section>

        <section class="dash-card p-5 md:p-6" aria-labelledby="liked-title">
          <h2 id="liked-title" class="text-[17px] font-semibold tracking-tight mb-4" style="color: var(--color-text);">Most-liked projects</h2>
          <p v-if="!report.liked_projects.length" class="text-[13px]" style="color: var(--color-text-tertiary);">No likes yet.</p>
          <ul v-else class="space-y-2">
            <li v-for="p in report.liked_projects" :key="p.id" class="flex items-center justify-between gap-3 text-[13px]">
              <span class="truncate" style="color: var(--color-text);">{{ p.name }}</span>
              <span class="inline-flex items-center gap-1 tabular-nums shrink-0" style="color: var(--color-text-secondary);">
                <UIcon name="i-lucide-heart" class="size-3.5" />{{ p.likes.toLocaleString() }}
              </span>
            </li>
          </ul>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped>
.an-step {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  border-radius: 9999px;
  color: var(--color-text-secondary);
  transition: background 0.15s ease;
}
.an-step:hover:not(:disabled) {
  background: var(--color-bg-secondary);
  color: var(--color-text);
}
.an-step:disabled {
  opacity: 0.35;
}
@media (max-width: 767.98px) {
  .an-step { width: 44px; height: 44px; }
}
</style>
