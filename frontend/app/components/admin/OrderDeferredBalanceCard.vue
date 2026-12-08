<script setup lang="ts">
// The order's DEFERRED balance — the last phase of a phased lump sum, paid off
// in any amounts, whenever the client can (Order::planView → DeferredBalance).
// Label as authored, total / paid / remaining, a progress bar, the invoice
// that takes the payments and every payment made against it. "Settle balance"
// opens the record-payment flow with the remaining amount pre-filled; the
// first payment issues the phase's invoice. The dashboard never computes the
// balance from anything (a profit-share clause is wording on paper) — it only
// holds what is left. Read-only otherwise: money is recorded in Payments.
import type { DeferredBalanceView } from '~/composables/paymentPlan'
import { fmtRm, invoicePillStatus } from '~/composables/paymentPlan'

const props = defineProps<{ orderId: number, balance: DeferredBalanceView }>()

// Of what has been paid + what is left (a discounted invoice can make that
// differ from the phase total, so the bar never overshoots).
const progress = computed(() => {
  const paid = Math.max(Number(props.balance.paid_myr) || 0, 0)
  const left = Math.max(Number(props.balance.remaining_myr) || 0, 0)
  return paid + left > 0 ? Math.min(100, (paid / (paid + left)) * 100) : 0
})

const settleHref = computed(() => `/admin/payments/new?order_id=${props.orderId}&deferred=1`)

function fmtDate(iso?: string | null) {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' })
}
</script>

<template>
  <div
    class="rounded-2xl border p-6 max-md:p-5"
    :style="{ background: 'var(--color-bg-elevated)', borderColor: 'var(--color-border)' }">
    <div class="flex items-center justify-between gap-3 mb-1">
      <p class="text-[11px] font-semibold uppercase tracking-widest" style="color: var(--color-text-tertiary);">Deferred balance</p>
      <AdminStatusPill v-if="balance.settled" status="paid" />
      <AdminDeferredTag v-else />
    </div>
    <!-- The phase label prints as authored — it is the founder's wording, not a formula. -->
    <p class="text-[14px] font-semibold max-md:break-words" style="color: var(--color-text);">{{ balance.name }}</p>
    <p class="text-[12px] mt-0.5" style="color: var(--color-text-tertiary);">Phase {{ balance.n }} · no due date · paid off in any amounts</p>

    <div class="grid grid-cols-3 gap-4 max-md:gap-3 mt-5">
      <div class="min-w-0">
        <p class="text-[11px] font-medium uppercase tracking-wider mb-1" style="color: var(--color-text-tertiary);">Total</p>
        <p class="text-[15px] font-bold"><PriceTag :min="balance.total_myr" :max="balance.total_myr" /></p>
      </div>
      <div class="min-w-0">
        <p class="text-[11px] font-medium uppercase tracking-wider mb-1" style="color: var(--color-text-tertiary);">Paid</p>
        <p class="text-[15px] font-semibold"><PriceTag :min="balance.paid_myr" :max="balance.paid_myr" /></p>
      </div>
      <div class="min-w-0">
        <p class="text-[11px] font-medium uppercase tracking-wider mb-1" style="color: var(--color-text-tertiary);">Remaining</p>
        <p class="text-[15px] font-bold"><PriceTag :min="balance.remaining_myr" :max="balance.remaining_myr" /></p>
      </div>
    </div>

    <div
      class="mt-4 h-1.5 rounded-full overflow-hidden" style="background: var(--color-bg-secondary);"
      role="progressbar" :aria-valuenow="Math.round(progress)" aria-valuemin="0" aria-valuemax="100" aria-label="Deferred balance paid">
      <div class="h-full rounded-full transition-[width] duration-500" :style="{ width: `${progress}%`, background: 'var(--color-success)' }" />
    </div>
    <p v-if="balance.carried_myr > 0" class="text-[11px] tabular-nums mt-2" style="color: var(--color-text-tertiary);">
      Includes RM {{ fmtRm(balance.carried_myr) }} carried from payments made before the revision.
    </p>

    <!-- The invoice that takes the payments (issued with the first one). -->
    <div class="mt-5 pt-5 border-t" style="border-color: var(--color-border);">
      <div v-if="balance.invoice" class="flex items-center justify-between gap-3 mb-3">
        <span class="text-[12px]" style="color: var(--color-text-secondary);">Invoice</span>
        <NuxtLink :to="`/admin/invoices/${balance.invoice.id}`" class="inline-flex items-center gap-2">
          <ReferenceCode :code="balance.invoice.number" :copyable="false" />
          <AdminStatusPill :status="invoicePillStatus(balance.invoice)" />
        </NuxtLink>
      </div>

      <div v-if="balance.payments.length" class="space-y-2">
        <NuxtLink
          v-for="p in balance.payments" :key="p.id" :to="`/admin/payments/${p.id}`"
          class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 transition-colors hover:bg-(--color-bg-secondary)"
          :style="{ borderColor: 'var(--color-border)' }">
          <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
              <ReferenceCode :code="p.payment_number" :copyable="false" />
              <AdminStatusPill :status="p.status" />
              <span v-if="p.type === 'refund'" class="text-[10px] font-semibold uppercase tracking-wider" style="color: var(--color-danger);">Refund</span>
            </div>
            <p class="text-[11px] mt-0.5 capitalize" style="color: var(--color-text-tertiary);">{{ p.method.replace('_', ' ') }} · {{ fmtDate(p.paid_at) }}</p>
          </div>
          <span class="text-[13px] font-semibold tabular-nums shrink-0" :style="{ color: p.amount_myr < 0 ? 'var(--color-danger)' : 'var(--color-text)' }">
            {{ p.amount_myr < 0 ? '−' : '' }}RM {{ fmtRm(Math.abs(p.amount_myr)) }}
          </span>
        </NuxtLink>
      </div>
      <p v-else class="text-[12px]" style="color: var(--color-text-tertiary);">
        No payments yet. The first one issues the Phase {{ balance.n }} invoice for what is left.
      </p>
    </div>

    <div v-if="!balance.settled" class="flex flex-wrap gap-2 pt-5 mt-5 border-t" style="border-color: var(--color-border);">
      <NuxtLink :to="settleHref" class="btn-pill btn-pill-primary text-[12px] max-md:flex-1 max-md:h-10!" style="height: 34px; padding: 0 16px;">
        Settle balance
      </NuxtLink>
    </div>
  </div>
</template>
