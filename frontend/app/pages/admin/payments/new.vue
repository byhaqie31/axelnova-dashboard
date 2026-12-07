<script setup lang="ts">
import { formatMyr } from '~/utils/money'
import type { DeferredBalanceView } from '~/composables/paymentPlan'
import { fmtRm } from '~/composables/paymentPlan'
definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

const route = useRoute()
const { apiFetch } = useAdminAuth()
const toast = useAdminToast()

interface OrderInvoice { id: number, number: string, status: string, amount_total: string, amount_paid: string | null, deferred?: boolean }
interface Order {
  id: number
  order_number: string
  name: string | null
  remaining_myr: number
  invoices?: OrderInvoice[]
  /** The deferred balance phase, when the order's plan has one (Order::planView). */
  payment_plan?: { deferred?: DeferredBalanceView | null } | null
}

// "Settle balance" (?deferred=1) pays toward the order's deferred balance. When
// the deferred phase has no open invoice yet, the allocation is this sentinel
// and the API issues the invoice with the payment (`deferred: true`).
const DEFERRED = 'deferred'

const orderId = computed(() => route.query.order_id ? String(route.query.order_id) : '')
const order = ref<Order | null>(null)
const loading = ref(true)
const error = ref('')
const saving = ref(false)

// Local YYYY-MM-DDTHH:mm for the datetime-local input — backend runs in the
// same timezone (Asia/Kuala_Lumpur), so the raw value parses as intended.
function nowLocal() {
  const d = new Date()
  d.setMinutes(d.getMinutes() - d.getTimezoneOffset())
  return d.toISOString().slice(0, 16)
}

const form = reactive({
  amount: '',
  method: 'fpx',
  // ?invoice_id pre-allocates (the "Record payment" shortcut on an invoice);
  // validated against the order's invoices once the order loads.
  invoice_id: route.query.invoice_id ? String(route.query.invoice_id) : '',
  reference: '',
  paid_at: nowLocal(),
  notes: '',
})

const methodOptions = [
  { value: 'card', label: 'Card' },
  { value: 'fpx', label: 'FPX' },
  { value: 'duitnow', label: 'DuitNow' },
  { value: 'bank_transfer', label: 'Bank transfer' },
  { value: 'cash', label: 'Cash' },
  { value: 'ewallet', label: 'E-wallet' },
  { value: 'other', label: 'Other' },
]

const deferredBalance = computed(() => order.value?.payment_plan?.deferred ?? null)
// The deferred phase still needs its first payment (no open invoice to allocate to).
const deferredUninvoiced = computed(() => {
  const d = deferredBalance.value
  return !!d && !d.settled && d.invoice?.status !== 'issued'
})

const invoiceItems = computed(() => [
  { label: '— Not allocated —', value: '' },
  ...(deferredUninvoiced.value && deferredBalance.value
    ? [{ label: `Deferred balance — issues the Phase ${deferredBalance.value.n} invoice`, value: DEFERRED }]
    : []),
  ...(order.value?.invoices ?? []).map(d => ({
    label: `${d.number} (${formatMyr(d.amount_total)})${d.deferred ? ' · deferred balance' : ''}`,
    value: String(d.id),
  })),
])

// Paying toward the deferred balance (its open invoice, or the sentinel)? Then
// the amount is capped at what is left on it — the API refuses anything more.
const deferredTarget = computed(() => {
  if (form.invoice_id === DEFERRED) return true
  return !!order.value?.invoices?.find(d => String(d.id) === form.invoice_id)?.deferred
})
const deferredLeft = computed(() => {
  if (form.invoice_id === DEFERRED) return Number(deferredBalance.value?.remaining_myr) || 0
  const inv = order.value?.invoices?.find(d => String(d.id) === form.invoice_id)
  return inv ? Math.max(Number(inv.amount_total) - Number(inv.amount_paid ?? 0), 0) : 0
})

async function fetchOrder() {
  if (!orderId.value) { error.value = 'No order specified.'; loading.value = false; return }
  loading.value = true
  error.value = ''
  try {
    const res = await apiFetch<{ data: Order }>(`/api/v1/admin/orders/${orderId.value}`)
    order.value = res.data
    // Drop a pre-allocated ?invoice_id that doesn't belong to this order.
    if (form.invoice_id && !res.data.invoices?.some(d => String(d.id) === form.invoice_id)) {
      form.invoice_id = ''
    }
    // "Settle balance": target the deferred balance — its open invoice, or the
    // sentinel that issues one with this payment.
    const deferred = res.data.payment_plan?.deferred
    if (route.query.deferred && deferred && !deferred.settled) {
      form.invoice_id = deferred.invoice?.status === 'issued' ? String(deferred.invoice.id) : DEFERRED
    }
    // No explicit allocation requested: preselect the order's only open
    // invoice so a plain "record payment" can't silently strand it unpaid.
    if (!form.invoice_id) {
      const openInvoices = (res.data.invoices ?? []).filter(d => d.status === 'issued')
      if (openInvoices.length === 1 && openInvoices[0]) form.invoice_id = String(openInvoices[0].id)
    }
    prefillAmount()
  }
  catch {
    error.value = 'Failed to load the order.'
  }
  finally {
    loading.value = false
  }
}

// Default the amount to what's actually owed: the allocated invoice's
// outstanding balance, or the order's remaining total when unallocated.
function prefillAmount() {
  if (form.invoice_id === DEFERRED) {
    const left = Number(deferredBalance.value?.remaining_myr) || 0
    form.amount = left > 0 ? String(Number(left.toFixed(2))) : ''
    return
  }
  if (form.invoice_id) {
    const inv = order.value?.invoices?.find(d => String(d.id) === form.invoice_id)
    if (inv) {
      const outstanding = Math.max(Number(inv.amount_total) - Number(inv.amount_paid ?? 0), 0)
      form.amount = outstanding > 0 ? String(Number(outstanding.toFixed(2))) : ''
      return
    }
  }
  const remaining = Number(order.value?.remaining_myr) || 0
  form.amount = remaining > 0 ? String(Number(remaining.toFixed(2))) : ''
}

// Re-sync when the allocation changes (picking an invoice, or clearing it).
watch(() => form.invoice_id, () => { if (order.value) prefillAmount() })

async function record() {
  if (!order.value) return
  if (!(Number(form.amount) > 0)) {
    toast.error('Enter an amount', 'The payment amount must be greater than zero.')
    return
  }
  if (!form.reference.trim()) {
    toast.error('Enter a reference', 'Every payment needs a traceable reference (transaction ID, transfer ref…).')
    return
  }
  if (deferredTarget.value && Number(form.amount) - deferredLeft.value > 0.004) {
    toast.error('Amount is more than the balance', `Only RM ${fmtRm(deferredLeft.value)} is left on the deferred balance.`)
    return
  }
  saving.value = true
  try {
    const body: Record<string, unknown> = { amount_myr: Number(form.amount), method: form.method, reference: form.reference.trim() }
    if (form.invoice_id === DEFERRED) body.deferred = true
    else if (form.invoice_id) body.invoice_id = Number(form.invoice_id)
    if (form.paid_at) body.paid_at = form.paid_at
    if (form.notes) body.notes = form.notes
    const res = await apiFetch<{ payment: { data: { id: number } } | { id: number } }>(
      `/api/v1/admin/orders/${order.value.id}/payments`, { method: 'POST', body },
    )
    const id = (res.payment as any).data?.id ?? (res.payment as any).id
    toast.success('Payment recorded', 'The order and invoice totals are updated.')
    await navigateTo(`/admin/payments/${id}`)
  }
  catch (e: unknown) {
    // Surface the API's reason (e.g. more than is left on the deferred balance).
    const data = (e as { data?: { message?: string, errors?: Record<string, string[]> } })?.data
    const reason = data?.errors ? Object.values(data.errors)[0]?.[0] : null
    toast.error('Couldn’t record payment', reason ?? data?.message ?? 'Please try again.')
  }
  finally {
    saving.value = false
  }
}

onMounted(fetchOrder)

</script>

<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">
    <NuxtLink
:to="orderId ? `/admin/orders/${orderId}` : '/admin/payments'"
      class="inline-flex items-center gap-2 text-[13px] mb-8 max-md:mb-5 max-md:py-1.5 transition-opacity hover:opacity-70 max-md:active:opacity-60" :style="{ color: 'var(--color-text-secondary)' }">
      <UIcon name="i-lucide-arrow-left" class="size-4" /> {{ orderId ? 'Back to order' : 'All payments' }}
    </NuxtLink>

    <div v-if="loading" class="text-center py-16" style="color: var(--color-text-secondary);">Loading…</div>
    <p v-else-if="error" class="text-[13px]" style="color: var(--color-danger);">{{ error }}</p>

    <template v-else-if="order">
      <h1 class="text-[24px] font-bold tracking-tight mb-1" style="color: var(--color-text);">Record payment</h1>
      <p class="text-[14px] mb-8 max-md:mb-6" style="color: var(--color-text-secondary);">
        For order <span class="font-mono" style="color: var(--color-accent);">{{ order.order_number }}</span> · {{ order.name ?? '—' }}
        <span v-if="Number(order.remaining_myr) > 0"> · {{ formatMyr(order.remaining_myr) }} remaining</span>
      </p>

      <div
class="rounded-2xl border p-6 max-md:p-5 space-y-5"
        :style="{ background: 'var(--color-bg-elevated)', borderColor: 'var(--color-border)' }">
        <div class="grid sm:grid-cols-2 gap-3">
          <label class="block">
            <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Amount (RM)</span>
            <input v-model="form.amount" type="number" min="0" step="0.01" placeholder="0.00" class="contact-input mt-1 w-full">
          </label>
          <label class="block">
            <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Paid at</span>
            <input v-model="form.paid_at" type="datetime-local" class="contact-input mt-1 w-full">
          </label>
        </div>

        <div>
          <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Method</span>
          <div class="flex flex-wrap gap-1.5 mt-1.5">
            <button
v-for="m in methodOptions" :key="m.value" type="button" class="standard-pill max-md:min-h-9"
              :style="form.method === m.value ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : {}"
              @click="form.method = m.value">{{ m.label }}</button>
          </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-3">
          <label class="block">
            <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Allocate to invoice</span>
            <AdminSelect v-model="form.invoice_id" class="mt-1" :items="invoiceItems" />
            <span v-if="deferredTarget" class="mt-1.5 flex items-start gap-1.5 text-[11px] tabular-nums" style="color: var(--color-text-secondary);">
              <UIcon name="i-lucide-hourglass" class="size-3.5 shrink-0 mt-px" style="color: var(--color-accent);" />
              <span>
                Deferred balance · RM {{ fmtRm(deferredLeft) }} left. Any amount up to that.
                <template v-if="form.invoice_id === DEFERRED">This first payment issues the Phase {{ deferredBalance?.n }} invoice.</template>
              </span>
            </span>
          </label>
          <label class="block">
            <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Reference <span :style="{ color: 'var(--color-danger)' }">*</span></span>
            <input v-model="form.reference" type="text" required placeholder="e.g. DuitNow ref" class="contact-input mt-1 w-full">
          </label>
        </div>

        <label class="block">
          <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Note (optional)</span>
          <input v-model="form.notes" type="text" placeholder="Internal note" class="contact-input mt-1 w-full">
        </label>

        <p class="text-[11px]" style="color: var(--color-text-tertiary);">Recording a payment updates the order's paid total and any allocated invoice automatically. Issue a receipt afterward from the payment's page.</p>

        <button
type="button" class="btn-pill btn-pill-primary w-full justify-center text-[13px]"
          :class="{ 'opacity-50': saving }" :disabled="saving" @click="record">
          {{ saving ? 'Recording…' : 'Record payment' }}
        </button>
      </div>
    </template>
  </div>
</template>

<style scoped>
/* Mobile: ≥16px form text stops iOS Safari zooming the page on focus. */
@media (max-width: 767.98px) {
  input:not([type='checkbox'], [type='radio'], [type='range'], [type='color'], [type='file']),
  :deep(input:not([type='checkbox'], [type='radio'], [type='range'], [type='color'], [type='file'])) { font-size: 16px; }
}
</style>
