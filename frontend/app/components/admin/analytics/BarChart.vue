<script setup lang="ts">
// One-series bar chart for the analytics page — monthly history, days of the
// month, weekdays, hours. Bars in --chart-primary with 4px rounded tops on a
// baseline hairline, 2px gaps; hover (mouse) or tap (touch) a column for its
// readout above the chart. Labels thin out so they never crowd. With
// `selectable`, clicking a column emits `select` (history opens that month).
import { labelEvery, type BarPoint } from '~/utils/analyticsReport'

const props = withDefaults(defineProps<{
  points: BarPoint[]
  /** What the chart shows, for screen readers. */
  title: string
  height?: number
  /** Roughly how many labels fit under the chart. */
  labelRoom?: number
  /** Index of a bar to mark as the current one (history: the open month). */
  current?: number | null
  selectable?: boolean
}>(), {
  height: 120,
  labelRoom: 8,
  current: null,
  selectable: false,
})

const emit = defineEmits<{ select: [index: number] }>()

const active = ref<number | null>(null)
const max = computed(() => Math.max(1, ...props.points.map(p => p.value)))
const every = computed(() => labelEvery(props.points.length, props.labelRoom))
watch(() => props.points, () => { active.value = null })

function onEnter(i: number, e: PointerEvent) {
  if (e.pointerType === 'mouse') active.value = i
}
function onLeave(e: PointerEvent) {
  if (e.pointerType === 'mouse') active.value = null
}
function onClick(i: number) {
  if (props.selectable) emit('select', i)
  else active.value = active.value === i ? null : i
}

const readout = computed(() => {
  const p = active.value === null ? null : props.points[active.value]
  return p ? (p.detail ?? `${p.label} · ${p.value.toLocaleString()}`) : null
})
</script>

<template>
  <div>
    <p class="text-[12px] h-5 tabular-nums truncate" style="color: var(--color-text-secondary);" aria-live="polite">{{ readout ?? ' ' }}</p>
    <div class="bc-plot" :class="{ 'has-current': current !== null }" :style="{ height: `${height}px` }" role="img" :aria-label="title">
      <button
        v-for="(p, i) in points" :key="i"
        type="button" class="bc-col" :class="{ 'is-selectable': selectable }"
        :tabindex="selectable ? 0 : -1" :aria-hidden="!selectable"
        :aria-label="selectable ? (p.detail ?? `${p.label} · ${p.value}`) : undefined"
        @pointerenter="onEnter(i, $event)" @pointerleave="onLeave($event)" @focus="active = i" @blur="active = null" @click="onClick(i)">
        <span
          class="bc-bar"
          :class="{ 'is-dim': active !== null && active !== i, 'is-current': current === i }"
          :style="{ height: p.value ? `${Math.max(3, (p.value / max) * 100)}%` : '2px' }" />
      </button>
    </div>
    <div class="flex mt-1.5" aria-hidden="true">
      <span
        v-for="(p, i) in points" :key="i"
        class="flex-1 min-w-0 text-center text-[10px] tabular-nums whitespace-nowrap"
        :style="{ color: current === i ? 'var(--color-text)' : 'var(--color-text-tertiary)', fontWeight: current === i ? 600 : 400 }">
        {{ i % every === 0 || i === points.length - 1 ? p.label : '' }}
      </span>
    </div>
  </div>
</template>

<style scoped>
.bc-plot {
  display: flex;
  align-items: flex-end;
  gap: 2px;
  border-bottom: 1px solid var(--color-border-strong);
}
/* The hit area is the whole column — wider and taller than the bar. */
.bc-col {
  display: flex;
  align-items: flex-end;
  flex: 1;
  min-width: 0;
  height: 100%;
  cursor: default;
}
.bc-col.is-selectable {
  cursor: pointer;
}
.bc-col:focus-visible {
  outline: 2px solid var(--color-accent);
  outline-offset: 2px;
  border-radius: 4px;
}
.bc-bar {
  display: block;
  width: 100%;
  border-radius: 4px 4px 0 0;
  background: var(--chart-primary);
  transition: opacity 0.15s ease;
}
/* History marks the open month: the others step back. */
.has-current .bc-bar {
  opacity: 0.55;
}
.has-current .bc-bar.is-current {
  opacity: 1;
}
.bc-col:hover .bc-bar,
.bc-col:focus-visible .bc-bar {
  opacity: 1;
}
.bc-bar.is-dim {
  opacity: 0.25;
}
@media (prefers-reduced-motion: reduce) {
  .bc-bar { transition: none; }
}
</style>
