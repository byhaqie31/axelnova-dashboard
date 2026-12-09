<script setup lang="ts">
// The dashboard's traffic card: views for the last 7 or 30 days, a daily bar
// strip that reads out each day's count — hover it with a mouse, or drag a
// finger across it on a phone (a vertical swipe still scrolls the page) — the
// top pages, and a link into the (month-by-month) analytics page.
// Feed: GET /api/v1/admin/analytics/overview?range=7d|30d.
import { barIndexAt } from '~/utils/dashboard'
import { pageLabel } from '~/utils/pageLabel'

interface Overview {
  views: { total: number, unique: number, series: { date: string, count: number }[] }
  topPaths: { path: string, count: number }[]
}

const { apiFetch } = useAdminAuth()

const range = ref<'7d' | '30d'>('7d')
const data = ref<Overview | null>(null)
const loading = ref(true)
const error = ref('')

async function load() {
  loading.value = true
  error.value = ''
  try {
    data.value = await apiFetch<Overview>(`/api/v1/admin/analytics/overview?range=${range.value}`)
  }
  catch {
    error.value = 'Couldn’t load traffic.'
  }
  finally {
    loading.value = false
  }
}
onMounted(load)
watch(range, () => { active.value = null; load() })

const series = computed(() => data.value?.views.series ?? [])
const max = computed(() => Math.max(1, ...series.value.map(s => s.count)))

// One bar's readout at a time, from the bar under the pointer. A mouse reads
// on hover and clears on leave; a finger reads from the first touch, follows
// the drag (the strip keeps the pointer, so it can wander off the edges) and
// leaves the last day showing — a tap on the day already showing clears it.
const strip = ref<HTMLElement | null>(null)
const active = ref<number | null>(null)
let dragging = false
let downOn: number | null = null
let moved = false

function barAt(e: PointerEvent): number | null {
  const el = strip.value
  if (!el) return null
  const r = el.getBoundingClientRect()
  const i = barIndexAt(e.clientX - r.left, r.width, series.value.length)
  return i < 0 ? null : i
}
function onDown(e: PointerEvent) {
  if (e.pointerType === 'mouse') return
  dragging = true
  moved = false
  downOn = active.value
  strip.value?.setPointerCapture(e.pointerId)
  active.value = barAt(e)
}
function onMove(e: PointerEvent) {
  if (e.pointerType === 'mouse' || dragging) {
    const i = barAt(e)
    if (dragging && i !== active.value) moved = true
    active.value = i
  }
}
function onUp() {
  if (!dragging) return
  dragging = false
  if (!moved && downOn !== null && downOn === active.value) active.value = null
}
function onLeave(e: PointerEvent) {
  if (e.pointerType === 'mouse') active.value = null
}
// The browser took the gesture for a scroll: put back what was showing.
function onCancel() {
  if (!dragging) return
  dragging = false
  active.value = downOn
}
const readout = computed(() => {
  const p = active.value === null ? null : series.value[active.value]
  if (!p) return null
  const day = new Date(`${p.date}T00:00:00`).toLocaleDateString('en-MY', { weekday: 'short', day: 'numeric', month: 'short' })
  return `${day} · ${p.count.toLocaleString()} ${p.count === 1 ? 'view' : 'views'}`
})

// The analytics page is by month now; it opens on the current one.
const analyticsLink = '/admin/analytics'
</script>

<template>
  <section class="dash-card p-5 md:p-6 flex flex-col" aria-labelledby="traffic-title">
    <div class="flex items-start justify-between gap-3 mb-3">
      <h2 id="traffic-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Traffic</h2>
      <div class="inline-flex rounded-full border p-0.5 shrink-0" :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }" role="group" aria-label="Range">
        <button
          v-for="r in [{ value: '7d', label: '7 days' }, { value: '30d', label: '30 days' }] as const" :key="r.value"
          type="button"
          class="px-3 py-1 max-md:py-1.5 rounded-full text-[12px] font-medium transition-colors"
          :aria-pressed="range === r.value"
          :style="range === r.value ? { background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : { color: 'var(--color-text-secondary)' }"
          @click="range = r.value">{{ r.label }}</button>
      </div>
    </div>

    <p v-if="error" class="text-[13px]" style="color: var(--color-danger);">{{ error }}</p>

    <!-- First load: the same skeleton as every dashboard card. -->
    <div v-else-if="!data" aria-hidden="true">
      <div class="flex items-baseline gap-4">
        <span class="skeleton h-7 w-20" />
        <span class="skeleton h-3.5 w-28" />
      </div>
      <span class="skeleton h-16 mt-7" />
      <div class="mt-4 space-y-2">
        <span v-for="n in 3" :key="n" class="skeleton h-3 w-3/4" />
      </div>
    </div>

    <template v-else>
      <div class="flex items-baseline gap-4">
        <p>
          <span class="text-[26px] font-bold tracking-tight tabular-nums" style="color: var(--color-text);">{{ data.views.total.toLocaleString() }}</span>
          <span class="text-[12px] ml-1.5" style="color: var(--color-text-secondary);">views</span>
        </p>
        <p class="text-[12px]" style="color: var(--color-text-secondary);">
          <span class="font-semibold tabular-nums" style="color: var(--color-text);">{{ data.views.unique.toLocaleString() }}</span> unique visitors
        </p>
      </div>

      <!-- Daily views: one series, so the title names it and no legend is needed. -->
      <div class="relative mt-3">
        <p class="text-[11px] h-4 tabular-nums" style="color: var(--color-text-secondary);" aria-live="polite">
          <template v-if="readout">{{ readout }}</template>
          <span v-else-if="series.length" class="md:hidden" style="color: var(--color-text-tertiary);">Drag across the bars to read each day</span>
        </p>
        <div
          ref="strip"
          class="traffic-bars" :class="{ 'is-loading': loading }"
          role="img" :aria-label="`Daily page views, last ${range === '30d' ? 30 : 7} days`"
          @pointerdown="onDown" @pointermove="onMove" @pointerup="onUp"
          @pointerleave="onLeave" @pointercancel="onCancel">
          <span v-for="(p, i) in series" :key="p.date" class="traffic-col">
            <span
              class="traffic-bar"
              :class="{ 'is-active': active === i, 'is-dim': active !== null && active !== i }"
              :style="{ height: p.count ? `${Math.max(6, (p.count / max) * 100)}%` : '2px' }" />
          </span>
        </div>
      </div>

      <ul v-if="data.topPaths.length" class="mt-4 space-y-1.5">
        <li v-for="p in data.topPaths.slice(0, 3)" :key="p.path" class="flex items-center justify-between gap-3 text-[12px]">
          <span class="truncate" style="color: var(--color-text);">{{ pageLabel(p.path) }}</span>
          <span class="tabular-nums shrink-0" style="color: var(--color-text-secondary);">{{ p.count.toLocaleString() }}</span>
        </li>
      </ul>

      <NuxtLink :to="analyticsLink" class="inline-flex items-center gap-1 mt-auto pt-3 text-[12px] font-medium self-start transition-opacity hover:opacity-70 max-md:py-2" style="color: var(--color-accent);">
        Open analytics
        <UIcon name="i-lucide-arrow-right" class="size-3.5" />
      </NuxtLink>
    </template>
  </section>
</template>

<style scoped>
/* touch-action: pan-y — a sideways drag reads the bars, an up/down swipe
   still scrolls the page. */
.traffic-bars {
  display: flex;
  align-items: flex-end;
  gap: 2px;
  height: 64px;
  border-bottom: 1px solid var(--color-border-strong);
  touch-action: pan-y;
  user-select: none;
  -webkit-user-select: none;
  -webkit-tap-highlight-color: transparent;
  transition: opacity 0.15s ease;
}
.traffic-bars.is-loading {
  opacity: 0.4;
}
/* Each day is a full-height column, so the bar under the pointer is found by
   position alone (barIndexAt), however short the bar is. */
.traffic-col {
  display: flex;
  align-items: flex-end;
  flex: 1;
  height: 100%;
  min-width: 0;
}
.traffic-bar {
  display: block;
  width: 100%;
  border-radius: 4px 4px 0 0;
  background: var(--chart-primary);
  transition: opacity 0.15s ease;
}
.traffic-bar.is-dim {
  opacity: 0.4;
}
@media (max-width: 767.98px) {
  .traffic-bars { height: 80px; }
}
@media (prefers-reduced-motion: reduce) {
  .traffic-bars, .traffic-bar { transition: none; }
}
</style>
