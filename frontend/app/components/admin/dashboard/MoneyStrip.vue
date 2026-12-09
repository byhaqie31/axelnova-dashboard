<script setup lang="ts">
// The dashboard's top line: contracted, collected and outstanding, each a
// link to the list behind it, with anything overdue flagged under
// outstanding. First thing on every screen, so the money never sits below
// "What's next" on a phone. The Overview card below keeps the split detail.
import { formatMyr } from '~/utils/money'
import { moneyHeadline, type DashboardCounts, type OrdersStats } from '~/utils/dashboard'

const props = defineProps<{
  counts: DashboardCounts | null
  stats: OrdersStats | null
}>()

const head = computed(() => (props.counts && props.stats ? moneyHeadline(props.stats, props.counts) : null))
const collectedPct = computed(() => {
  const h = head.value
  return h && h.contracted > 0 ? Math.round((h.collected / h.contracted) * 100) : null
})
</script>

<template>
  <section class="dash-card money-strip" aria-label="Money">
    <!-- Contracted: a full-width lead on a phone, a third on wider screens. -->
    <div class="money-cell max-md:col-span-2">
      <NuxtLink to="/admin/orders" class="money-main">
        <span class="money-label">Contracted</span>
        <span v-if="head" class="money-value money-value-lead">{{ formatMyr(head.contracted) }}</span>
        <span v-else class="skeleton h-7 w-36 my-0.5" />
      </NuxtLink>
      <p class="money-hint">
        <template v-if="stats">{{ stats.active_count }} active {{ stats.active_count === 1 ? 'order' : 'orders' }}</template>
        <span v-else class="skeleton h-3 w-20" />
      </p>
    </div>

    <div class="money-cell">
      <NuxtLink to="/admin/payments" class="money-main">
        <span class="money-label">Collected</span>
        <span v-if="head" class="money-value">{{ formatMyr(head.collected) }}</span>
        <span v-else class="skeleton h-6 w-28 my-0.5" />
      </NuxtLink>
      <p class="money-hint">
        <template v-if="head">{{ collectedPct === null ? 'Nothing contracted yet' : `${collectedPct}% of contracted` }}</template>
        <span v-else class="skeleton h-3 w-20" />
      </p>
    </div>

    <div class="money-cell">
      <NuxtLink to="/admin/invoices?status=issued" class="money-main">
        <span class="money-label">Outstanding</span>
        <span v-if="head" class="money-value">{{ formatMyr(head.outstanding) }}</span>
        <span v-else class="skeleton h-6 w-28 my-0.5" />
      </NuxtLink>
      <NuxtLink
        v-if="head?.overdueCount"
        to="/admin/invoices?status=overdue"
        class="money-hint money-flag"
        :title="`${head.overdueCount} overdue ${head.overdueCount === 1 ? 'invoice' : 'invoices'}`">
        <UIcon name="i-lucide-triangle-alert" class="size-3.5 shrink-0" />
        <span class="truncate">{{ formatMyr(head.overdueMyr) }} overdue</span>
      </NuxtLink>
      <p v-else class="money-hint">
        <template v-if="head">Nothing overdue</template>
        <span v-else class="skeleton h-3 w-20" />
      </p>
    </div>
  </section>
</template>

<style scoped>
/* Hairline dividers: the grid's 1px gaps show the border colour through. */
.money-strip {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1px;
  overflow: hidden;
  background: var(--color-border);
}
@media (min-width: 768px) {
  .money-strip { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
.money-cell {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  padding: 10px;
  background: var(--color-bg-elevated);
}
.money-main {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 6px 8px;
  border-radius: 10px;
  transition: background 0.15s ease;
}
.money-main:hover,
.money-main:focus-visible { background: var(--color-bg-secondary); }
.money-label {
  font-size: 11px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--color-text-tertiary);
}
.money-value {
  font-size: 17px;
  font-weight: 700;
  letter-spacing: -0.02em;
  font-variant-numeric: tabular-nums;
  color: var(--color-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.money-value-lead { font-size: 22px; }
.money-hint {
  display: flex;
  align-items: center;
  gap: 4px;
  min-height: 20px;
  padding: 0 8px 2px;
  font-size: 12px;
  color: var(--color-text-secondary);
}
.money-flag {
  align-self: flex-start;
  max-width: 100%;
  margin-left: 0;
  border-radius: 8px;
  color: var(--color-danger);
  font-weight: 500;
  transition: background 0.15s ease;
}
.money-flag:hover,
.money-flag:focus-visible { background: var(--color-danger-soft); }
@media (min-width: 768px) {
  .money-cell { padding: 12px; }
  .money-value,
  .money-value-lead { font-size: 22px; }
}
@media (prefers-reduced-motion: reduce) {
  .money-main, .money-flag { transition: none; }
}
</style>
