<script setup lang="ts">
// The dashboard's left column: the business at a glance, as a list. A thin
// split bar shows where the contracted money is (the total itself heads the
// page, in the money strip), then fold-away groups — Money, Sales, Website —
// each row a link to the list behind it. Deliberately a list, not hero
// numbers: the money stays readable without taking over the page.
import { formatMyr } from '~/utils/money'
import { moneySplit, segmentShare, type DashboardCounts, type OrdersStats } from '~/utils/dashboard'

const props = defineProps<{
  counts: DashboardCounts | null
  stats: OrdersStats | null
}>()

type GroupKey = 'money' | 'sales' | 'site'
// Which groups are folded — kept for the visit. All open on a wide screen; on
// a phone only Money starts open, so the card stays short. The server can't
// know the screen, so until mount the phone default comes from CSS
// (.fold-on-phone) and onMounted turns it into real state — no flash either way.
const PHONE_FOLDED: GroupKey[] = ['sales', 'site']
const folded = ref<Set<GroupKey>>(new Set())
const mounted = ref(false)
onMounted(() => {
  if (window.matchMedia('(max-width: 767.98px)').matches) folded.value = new Set(PHONE_FOLDED)
  mounted.value = true
})
function toggle(key: GroupKey) {
  const next = new Set(folded.value)
  if (next.has(key)) next.delete(key)
  else next.add(key)
  folded.value = next
}
/** Folded by the phone default, before mount has settled real state. */
function phoneDefault(key: GroupKey) {
  return !mounted.value && PHONE_FOLDED.includes(key)
}

const split = computed(() => (props.counts && props.stats ? moneySplit(props.stats, props.counts) : null))
// The bar shows only the coloured parts' widths; "not yet billed" is the track.
const barSegments = computed(() => split.value?.segments.filter(s => s.color && s.amount > 0) ?? [])
const hovered = ref<string | null>(null)

interface Row { label: string, value: string, to: string, hint?: string, alert?: boolean }

const salesRows = computed<Row[]>(() => {
  const c = props.counts
  if (!c) return []
  return [
    { label: 'New inquiries', value: String(c.inquiries_new), to: '/admin/inquiries?status=new', hint: c.collab_enquiries_new ? `+${c.collab_enquiries_new} collaboration` : undefined },
    { label: 'Draft quotations', value: String(c.quotations_draft), to: '/admin/quotations?status=draft' },
    { label: 'Awaiting reply', value: String(c.quotations_sent), to: '/admin/quotations?status=sent' },
    { label: 'Won', value: c.quotations_conversion_pct === null ? '—' : `${c.quotations_conversion_pct}%`, to: '/admin/quotations?status=accepted', hint: 'of quotes decided' },
    { label: 'Active orders', value: String(c.orders_active), to: '/admin/orders', hint: `${c.orders_total} in all` },
    { label: 'Referrals', value: String(c.referrals_active), to: '/admin/referrals?view=referrals' },
  ]
})
</script>

<template>
  <section class="dash-card p-5 md:p-6" aria-labelledby="overview-title">
    <h2 id="overview-title" class="text-[17px] font-semibold tracking-tight mb-4" style="color: var(--color-text);">Overview</h2>

    <!-- Where the contracted money is (the total heads the page, in the money strip) -->
    <div class="pb-4 mb-1 border-b" :style="{ borderColor: 'var(--color-border)' }">
      <p class="text-[13px] font-semibold" style="color: var(--color-text);">Where the money is</p>
      <div
        v-if="split"
        class="split-bar mt-3"
        role="img"
        :aria-label="split.segments.map(s => `${s.label} ${formatMyr(s.amount)}`).join(', ')">
        <span
          v-for="seg in barSegments" :key="seg.key"
          class="split-seg"
          :class="{ 'is-dim': hovered && hovered !== seg.key }"
          :style="{ width: `${segmentShare(seg.amount, split.segments)}%`, background: seg.color! }" />
      </div>
      <span v-else class="skeleton h-2 mt-3 rounded-full" />
    </div>

    <!-- Money -->
    <div class="dash-group">
      <button type="button" class="dash-group-head" :aria-expanded="!folded.has('money')" @click="toggle('money')">
        <UIcon name="i-lucide-chevron-down" class="dash-chevron size-4" :class="{ 'is-folded': folded.has('money') }" />
        Money
      </button>
      <ul v-show="!folded.has('money')" class="space-y-0.5">
        <template v-if="split">
          <li v-for="seg in split.segments" :key="seg.key">
            <NuxtLink
              :to="seg.to" class="dash-row"
              @pointerenter="hovered = seg.key" @pointerleave="hovered = null" @focus="hovered = seg.key" @blur="hovered = null">
              <span class="flex items-center gap-2 min-w-0">
                <span
                  class="size-2.5 rounded-full shrink-0"
                  :style="seg.color ? { background: seg.color } : { boxShadow: 'inset 0 0 0 1.5px var(--color-border-strong)' }" />
                <span class="truncate">{{ seg.label }}</span>
                <span v-if="seg.key === 'invoiced' && counts?.invoices_open" class="dash-count">{{ counts.invoices_open }}</span>
              </span>
              <span class="tabular-nums shrink-0">{{ formatMyr(seg.amount) }}</span>
            </NuxtLink>
            <!-- Overdue sits under "Waiting on invoices", never as its own colour. -->
            <NuxtLink
              v-if="seg.key === 'invoiced' && counts?.invoices_overdue"
              to="/admin/invoices?status=overdue" class="dash-row dash-row-sub" style="color: var(--color-danger);">
              <span class="flex items-center gap-1.5 min-w-0">
                <UIcon name="i-lucide-triangle-alert" class="size-3.5 shrink-0" />
                <span class="truncate">{{ counts.invoices_overdue }} overdue</span>
              </span>
              <span class="tabular-nums shrink-0">{{ formatMyr(counts.invoices_overdue_myr) }}</span>
            </NuxtLink>
          </li>
        </template>
        <template v-else>
          <li v-for="n in 4" :key="n" class="dash-row" aria-hidden="true">
            <span class="skeleton h-3.5 w-28" />
            <span class="skeleton h-3.5 w-16" />
          </li>
        </template>
      </ul>
    </div>

    <!-- Sales -->
    <div class="dash-group" :class="{ 'fold-on-phone': phoneDefault('sales') }">
      <button type="button" class="dash-group-head" :aria-expanded="!folded.has('sales')" @click="toggle('sales')">
        <UIcon name="i-lucide-chevron-down" class="dash-chevron size-4" :class="{ 'is-folded': folded.has('sales') }" />
        Sales
        <span v-if="counts?.inquiries_new && folded.has('sales')" class="dash-count ml-auto">{{ counts.inquiries_new }} new</span>
      </button>
      <ul v-show="!folded.has('sales')" class="space-y-0.5">
        <template v-if="counts">
          <li v-for="row in salesRows" :key="row.label">
            <NuxtLink :to="row.to" class="dash-row">
              <span class="min-w-0">
                <span class="block truncate">{{ row.label }}</span>
                <span v-if="row.hint" class="block text-[11px] truncate" style="color: var(--color-text-tertiary);">{{ row.hint }}</span>
              </span>
              <span class="tabular-nums shrink-0 font-semibold">{{ row.value }}</span>
            </NuxtLink>
          </li>
        </template>
        <template v-else>
          <li v-for="n in 4" :key="n" class="dash-row" aria-hidden="true">
            <span class="skeleton h-3.5 w-24" />
            <span class="skeleton h-3.5 w-8" />
          </li>
        </template>
      </ul>
    </div>

    <!-- Website -->
    <div class="dash-group" :class="{ 'fold-on-phone': phoneDefault('site') }">
      <button type="button" class="dash-group-head" :aria-expanded="!folded.has('site')" @click="toggle('site')">
        <UIcon name="i-lucide-chevron-down" class="dash-chevron size-4" :class="{ 'is-folded': folded.has('site') }" />
        Website
      </button>
      <ul v-show="!folded.has('site')">
        <li>
          <NuxtLink to="/admin/analytics" class="dash-row">
            <span class="truncate">Page views, last 7 days</span>
            <span v-if="counts" class="tabular-nums shrink-0 font-semibold">{{ counts.views_7d.toLocaleString() }}</span>
            <span v-else class="skeleton h-3.5 w-10" />
          </NuxtLink>
        </li>
      </ul>
    </div>
  </section>
</template>

<style scoped>
/* Thin segmented bar (dataviz: a split read beside its figures) — 2px surface
   gaps between parts, rounded ends; the empty track is "not yet billed". */
.split-bar {
  display: flex;
  gap: 2px;
  height: 8px;
  border-radius: 9999px;
  overflow: hidden;
  background: var(--color-bg-secondary);
}
.split-seg {
  height: 100%;
  min-width: 3px;
  transition: opacity 0.15s ease;
}
.split-seg.is-dim {
  opacity: 0.35;
}
.dash-group {
  padding-top: 12px;
}
.dash-group-head {
  display: flex;
  align-items: center;
  gap: 6px;
  width: 100%;
  margin-bottom: 4px;
  padding: 4px 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--color-text);
}
.dash-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  min-height: 36px;
  padding: 6px 8px 6px 22px;
  margin-inline: -8px 0;
  border-radius: 10px;
  font-size: 13px;
  color: var(--color-text-secondary);
  transition: background 0.15s ease, color 0.15s ease;
}
.dash-row:hover,
.dash-row:focus-visible {
  background: var(--color-bg-secondary);
  color: var(--color-text);
}
.dash-row-sub {
  min-height: 30px;
  padding-left: 40px;
  font-size: 12px;
}
.dash-count {
  font-size: 11px;
  font-weight: 600;
  padding: 0 6px;
  border-radius: 9999px;
  background: var(--color-bg-secondary);
  color: var(--color-text-secondary);
}
.dash-chevron {
  flex: none;
  transition: transform 0.2s ease;
}
.dash-chevron.is-folded { transform: rotate(-90deg); }
@media (max-width: 767.98px) {
  .dash-row { min-height: 44px; }
  .dash-group-head { min-height: 44px; }
  /* The phone default before mount (see the script): folded by CSS. */
  .fold-on-phone ul { display: none; }
  .fold-on-phone .dash-chevron { transform: rotate(-90deg); }
}
@media (prefers-reduced-motion: reduce) {
  .split-seg, .dash-chevron { transition: none; }
}
</style>
