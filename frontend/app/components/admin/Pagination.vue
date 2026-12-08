<script setup lang="ts">
// A list's footer: how many rows a page shows (10 / 20 / 50 pills) with the
// range on show, and borderless Prev / Next. v-model:page and
// v-model:per-page; the parent sends both to its API (`page`, `per_page`) and
// goes back to page 1 when the size changes. Hidden when there is nothing to
// page through or resize.
const props = withDefaults(defineProps<{
  page: number
  lastPage: number
  perPage: number
  /** All matching rows, for "1–20 of 27". */
  total?: number | null
  perPageOptions?: number[]
}>(), {
  total: null,
  perPageOptions: () => [10, 20, 50],
})

const emit = defineEmits<{
  'update:page': [value: number]
  'update:perPage': [value: number]
}>()

const smallest = computed(() => Math.min(...props.perPageOptions))
const visible = computed(() => props.lastPage > 1 || (props.total ?? 0) > smallest.value)

const range = computed(() => {
  if (props.total == null || props.total === 0) return null
  const from = (props.page - 1) * props.perPage + 1
  const to = Math.min(props.page * props.perPage, props.total)
  return `${from}–${to} of ${props.total}`
})

function go(page: number) {
  if (page >= 1 && page <= props.lastPage && page !== props.page) emit('update:page', page)
}
</script>

<template>
  <div v-if="visible" class="flex flex-col-reverse md:flex-row items-center justify-between gap-3 mt-6">
    <div class="flex items-center flex-wrap justify-center gap-x-2.5 gap-y-1.5">
      <span class="text-[11px] font-medium uppercase tracking-wide" style="color: var(--color-text-tertiary);">Per page</span>
      <div class="flex gap-1" role="group" aria-label="Rows per page">
        <button
          v-for="n in perPageOptions" :key="n"
          type="button"
          class="standard-pill tabular-nums max-md:py-2! max-md:px-3.5!"
          :aria-pressed="perPage === n"
          :style="perPage === n ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : {}"
          @click="perPage !== n && emit('update:perPage', n)">{{ n }}</button>
      </div>
      <span v-if="range" class="text-[12px] tabular-nums" style="color: var(--color-text-secondary);">{{ range }}</span>
    </div>

    <nav v-if="lastPage > 1" class="flex items-center gap-1" aria-label="Pages">
      <button type="button" class="pager-btn" :disabled="page <= 1" @click="go(page - 1)">
        <UIcon name="i-lucide-arrow-left" class="size-4" />
        Prev
      </button>
      <span class="text-[13px] tabular-nums px-1.5" style="color: var(--color-text-secondary);">{{ page }} / {{ lastPage }}</span>
      <button type="button" class="pager-btn" :disabled="page >= lastPage" @click="go(page + 1)">
        Next
        <UIcon name="i-lucide-arrow-right" class="size-4" />
      </button>
    </nav>
  </div>
</template>

<style scoped>
/* Borderless: just the label, a soft fill on hover. */
.pager-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  height: 36px;
  padding: 0 0.875rem;
  border-radius: 9999px;
  font-size: 13px;
  font-weight: 500;
  color: var(--color-text);
  background: transparent;
  transition: background 0.15s ease;
}
.pager-btn:hover:not(:disabled) {
  background: var(--color-bg-secondary);
}
.pager-btn:disabled {
  color: var(--color-text-tertiary);
  cursor: default;
}
@media (max-width: 767.98px) {
  .pager-btn {
    height: 44px;
  }
}
</style>
