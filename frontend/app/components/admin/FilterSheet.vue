<script setup lang="ts">
// Phones only (< md): a list page's filters folded into one button at the
// right of the filter row, with the record total on its own line below it,
// right-aligned (the root is `display: contents`, so the button and the total
// are items of the page's flex-wrap row; the total takes a full line,
// `order-last`). A row with no search passes `inline-total` to keep the total
// on the same line, at the left, rather than leave the button alone on a
// row. The sheet must be the row's last child, and the row keeps `mb-6`
// (the total pulls into it to sit just above the first card). The desktop controls
// (AdminStatusFilter dropdowns, the AdminFilterMenu popover) stack into extra
// rows on a phone, so pages hide them below md (`max-md:hidden`) and list the
// same filters in this sheet instead: each an AdminFilterPills group (or any
// control). A tap applies at once and the list behind reloads; the footer
// carries the live total, so "Show 9 results" only closes the sheet. Desktop
// never renders it. See UI-STANDARDS §12.11.
const props = withDefaults(defineProps<{
  /** Filters moved off their default: the badge on the button, and "Clear all". */
  activeCount?: number
  /** Records matching right now: beside the button and in the footer. */
  total?: number | null
  title?: string
  /** Total on the button's line (rows with no search) instead of the line below. */
  inlineTotal?: boolean
}>(), {
  activeCount: 0,
  total: null,
  title: 'Filters',
  inlineTotal: false,
})

const emit = defineEmits<{ clear: [] }>()

const open = ref(false)
const trigger = ref<HTMLButtonElement | null>(null)
const sheet = ref<HTMLElement | null>(null)
const titleId = useId()

// The page behind stays put while the sheet is up (the sheet's own list
// still scrolls — VueUse lets scrollable areas through).
const scrollLocked = useScrollLock(import.meta.client ? document.body : null)

watch(open, async (isOpen) => {
  scrollLocked.value = isOpen
  if (isOpen) {
    await nextTick()
    sheet.value?.focus()
  }
  else {
    trigger.value?.focus()
  }
})

// Leaving the page closes it (and releases the scroll lock).
const route = useRoute()
watch(() => route.fullPath, () => { open.value = false })
onBeforeUnmount(() => { scrollLocked.value = false })

const showLabel = computed(() => {
  if (props.total == null) return 'Show results'
  return `Show ${props.total.toLocaleString()} ${props.total === 1 ? 'result' : 'results'}`
})
</script>

<template>
  <div class="contents md:hidden">
    <!-- Below the button it labels the list: more air above (20px from the
         search) than below (10px to the first card, pulling into the row's
         mb-6). Kept in place, hidden, until the count loads so the list
         doesn't shift down when it arrives. -->
    <span
      v-if="total != null || !inlineTotal"
      class="flex items-center gap-1.5"
      :class="[inlineTotal ? '' : 'order-last basis-full justify-end mt-2 -mb-3.5', { invisible: total == null }]">
      <span class="text-[11px] font-medium uppercase tracking-wide" style="color: var(--color-text-tertiary);">Total</span>
      <span class="text-[14px] font-bold tabular-nums leading-none" style="color: var(--color-text);">{{ (total ?? 0).toLocaleString() }}</span>
    </span>

    <button
      ref="trigger"
      type="button"
      aria-haspopup="dialog"
      :aria-expanded="open"
      :aria-label="activeCount ? `${title}, ${activeCount} on` : title"
      class="relative ml-auto shrink-0 inline-flex items-center justify-center size-10 rounded-full border transition-colors"
      :style="{
        borderColor: activeCount ? 'var(--color-accent)' : 'var(--color-border-strong)',
        background: activeCount ? 'var(--color-accent-soft)' : 'var(--color-bg-elevated)',
        color: activeCount ? 'var(--color-accent)' : 'var(--color-text)',
      }"
      @click="open = true">
      <UIcon name="i-lucide-sliders-horizontal" class="size-4" />
      <span
        v-if="activeCount"
        class="absolute -top-1 -right-1 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full text-[10px] font-bold leading-none"
        :style="{ background: 'var(--color-accent)', color: 'var(--color-on-accent)' }">{{ activeCount }}</span>
    </button>

    <Teleport to="body">
      <Transition name="sheet-scrim">
        <div v-if="open" class="admin-sheet-scrim md:hidden" aria-hidden="true" @click="open = false" />
      </Transition>
      <Transition name="sheet-rise">
        <div
          v-if="open"
          ref="sheet"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
          class="admin-sheet md:hidden"
          @keydown.esc="open = false">
          <button type="button" class="admin-drop-grabber shrink-0" aria-label="Close filters" @click="open = false" />
          <div class="flex items-center justify-between gap-3 px-5 pb-3">
            <h2 :id="titleId" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">{{ title }}</h2>
            <button
              v-if="activeCount"
              type="button"
              class="text-[13px] font-medium py-2 transition-opacity active:opacity-70"
              style="color: var(--color-accent);"
              @click="emit('clear')">
              Clear all
            </button>
          </div>
          <div class="admin-sheet-body space-y-5" data-lenis-prevent>
            <slot />
          </div>
          <div class="admin-sheet-foot">
            <button type="button" class="btn-pill btn-pill-primary flex-1 h-11! text-[14px]" @click="open = false">
              {{ showLabel }}
            </button>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<style scoped>
/* Rises from the bottom edge with an exponential ease-out; drops faster. */
.sheet-rise-enter-active { transition: transform 0.32s cubic-bezier(0.16, 1, 0.3, 1); }
.sheet-rise-leave-active { transition: transform 0.2s cubic-bezier(0.4, 0, 1, 1); }
.sheet-rise-enter-from,
.sheet-rise-leave-to { transform: translateY(100%); }
.sheet-scrim-enter-active,
.sheet-scrim-leave-active { transition: opacity 0.2s ease; }
.sheet-scrim-enter-from,
.sheet-scrim-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) {
  .sheet-rise-enter-active,
  .sheet-rise-leave-active,
  .sheet-scrim-enter-active,
  .sheet-scrim-leave-active { transition: none; }
}
</style>
