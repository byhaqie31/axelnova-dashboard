<script setup lang="ts">
// "Deferred" chip for the deferred balance phase — on the builder's phase row,
// the order's plan card and balance card, and invoice lists / detail. The
// deferred phase is paid off in any amounts, whenever the client can: no due
// date, never overdue. Neutral on purpose — status colours are reserved for
// state, and a deferred balance is not a warning.
withDefaults(defineProps<{ label?: string }>(), { label: 'Deferred' })
</script>

<template>
  <span
    class="inline-flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wider px-1.5 py-0.5 rounded whitespace-nowrap"
    :style="{ background: 'var(--color-bg-secondary)', color: 'var(--color-text-secondary)' }"
  >
    <UIcon name="i-lucide-hourglass" class="size-3" aria-hidden="true" />
    {{ label }}
  </span>
</template>
