<script setup lang="ts">
// A meter list (dataviz: several ratios, one per named row): a name, a thin bar
// and a figure per row, bars aligned, one hue. Used for sources, devices,
// browsers, systems, countries and visit length. Bars are a share of the
// whole, printed beside the count. Order is the caller's — visit length keeps
// its buckets in order rather than ranking them.
import type { MeterRow } from '~/utils/analyticsReport'

const props = withDefaults(defineProps<{
  rows: MeterRow[]
  /** The noun after the count — "visits". */
  unit?: string
  empty?: string
  limit?: number
}>(), {
  unit: '',
  empty: 'Nothing yet.',
  limit: 10,
})

const total = computed(() => props.rows.reduce((s, r) => s + r.value, 0))
const shown = computed(() => props.rows.slice(0, props.limit))

function share(value: number): number {
  return total.value ? (value / total.value) * 100 : 0
}
</script>

<template>
  <p v-if="!rows.length || !total" class="text-[13px] py-2" style="color: var(--color-text-tertiary);">{{ empty }}</p>
  <ul v-else class="space-y-2.5">
    <li v-for="row in shown" :key="row.label" class="min-w-0">
      <div class="flex items-baseline justify-between gap-3 text-[13px]">
        <span class="min-w-0 truncate" style="color: var(--color-text);">
          {{ row.label }}
          <span v-if="row.hint" class="text-[11px] ml-1" style="color: var(--color-text-tertiary);">{{ row.hint }}</span>
        </span>
        <span class="shrink-0 tabular-nums" style="color: var(--color-text-secondary);">
          {{ row.value.toLocaleString() }}<template v-if="unit"> {{ unit }}</template>
          <span class="inline-block w-11 text-right text-[11px]" style="color: var(--color-text-tertiary);">{{ Math.round(share(row.value)) }}%</span>
        </span>
      </div>
      <div class="meter-track mt-1">
        <span class="meter-fill" :style="{ width: `${share(row.value)}%` }" />
      </div>
    </li>
  </ul>
</template>

<style scoped>
.meter-track {
  height: 6px;
  border-radius: 9999px;
  background: var(--color-bg-secondary);
  overflow: hidden;
}
.meter-fill {
  display: block;
  height: 100%;
  min-width: 2px;
  border-radius: 9999px;
  background: var(--chart-primary);
}
</style>
