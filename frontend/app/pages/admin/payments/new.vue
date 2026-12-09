<script setup lang="ts">
import { formatMyr } from '~/utils/money'
import type { DeferredBalanceView } from '~/composables/paymentPlan'
import { fmtRm } from '~/composables/paymentPlan'
import type { TeamRosterRow } from '~/components/admin/TeamPaymentForm.vue'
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

// Opened without ?order_id (the dashboard's "Record payment" shortcut), the
// page first asks what is being recorded: money a client paid toward an open
// invoice (pick it — the form below takes over, already allocated), a
// standalone company expense (the Spending ledger's form), or a one-off team
// payment (Payroll's one-time payout — founder-only, like Payroll). Orders
// never come into it: the invoice carries its own.
interface PickInvoice {
  id: number
  invoice_number: string
  order_id: number
  name: string | null
  amount_total: string
  amount_paid: string | null
  due_at: string | null
  is_overdue: boolean
  deferred: boolean
}
type Kind = 'invoice' | 'expense' | 'team'
const { me } = useAdminMe()
// Role is unset until /admin/me carries it — permissive then, as the nav is.
const isFounder = computed(() => me.value?.role == null || me.value.role === 'founder')
const kinds = computed(() => [
  { value: 'invoice' as const, label: 'Invoice payment', hint: 'A client paid an invoice', icon: 'i-lucide-receipt-text' },
  { value: 'expense' as const, label: 'Expense', hint: 'Money the company spent', icon: 'i-lucide-receipt' },
  ...(isFounder.value ? [{ value: 'team' as const, label: 'Team or collaborator', hint: 'A bonus, payout or agreed-terms payment', icon: 'i-lucide-banknote' }] : []),
])
const queryKind = String(route.query.kind ?? '')
const kind = ref<Kind>(queryKind === 'expense' || queryKind === 'team' ? queryKind : 'invoice')

// The team roster loads the first time Team is picked (Payroll's own feed).
const roster = ref<TeamRosterRow[]>([])
const rosterState = ref<'idle' | 'loading' | 'ready' | 'forbidden' | 'error'>('idle')
async function loadRoster() {
  rosterState.value = 'loading'
  try {
    const res = await apiFetch<{ data: TeamRosterRow[] }>('/api/v1/admin/payroll/roster')
    roster.value = res.data
    rosterState.value = 'ready'
  }
  catch (e: unknown) {
    rosterState.value = (e as { status?: number } | null)?.status === 403 ? 'forbidden' : 'error'
  }
}
watch(kind, (k) => {
  // Client-only: the admin API needs the browser session.
  if (import.meta.client && k === 'team' && rosterState.value !== 'ready' && rosterState.value !== 'loading') loadRoster()
}, { immediate: true })
const pickInvoices = ref<PickInvoice[]>([])
const pickTotal = ref(0)
const pickSearch = ref('')
const pickLoading = ref(false)
const pickError = ref('')

function outstanding(i: { amount_total: string, amount_paid: string | null }) {
  return Math.max(Number(i.amount_total) - Number(i.amount_paid ?? 0), 0)
}
function fmtDay(iso: string) {
  return new Date(`${iso}T00:00:00`).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' })
}
function dueLine(i: PickInvoice) {
  if (i.deferred) return 'Deferred balance'
  if (!i.due_at) return 'No due date'
  return `${i.is_overdue ? 'Overdue · due' : 'Due'} ${fmtDay(i.due_at)}`
}

const loading = ref(true)
const error = ref('')
const saving = ref(false)

// The invoice the page was opened for (?invoice_id), once its order has loaded.
const forInvoice = computed(() => {
  const id = route.query.invoice_id ? String(route.query.invoice_id) : ''
  return (id && order.value?.invoices?.find(d => String(d.id) === id)) || null
})
// Where the top link leads: back to the chooser when the invoice was picked there.
const back = computed(() => {
  if (!orderId.value) return { to: '/admin/payments', label: 'All payments' }
  if (route.query.from === 'pick') return { to: '/admin/payments/new', label: 'Choose another invoice' }
  return { to: `/admin/orders/${orderId.value}`, label: 'Back to order' }
})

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

async function fetchPickInvoices() {
  pickLoading.value = true
  pickError.value = ''
  try {
    // "issued" = every open invoice, part-paid ones included.
    const params = new URLSearchParams({ status: 'issued' })
    if (pickSearch.value.trim()) params.set('search', pickSearch.value.trim())
    const res = await apiFetch<{ data: PickInvoice[], meta?: { total?: number } }>(`/api/v1/admin/invoices?${params}`)
    // Overdue first — the ones most likely being paid; newest-issued within each.
    pickInvoices.value = [...res.data.filter(i => i.is_overdue), ...res.data.filter(i => !i.is_overdue)]
    pickTotal.value = res.meta?.total ?? res.data.length
  }
  catch {
    pickError.value = 'Failed to load invoices. Check your session.'
  }
  finally {
    pickLoading.value = false
  }
}

let pickTimer: ReturnType<typeof setTimeout>
watch(pickSearch, () => {
  clearTimeout(pickTimer)
  pickTimer = setTimeout(fetchPickInvoices, 300)
})
onBeforeUnmount(() => clearTimeout(pickTimer))

async function fetchOrder() {
  if (!orderId.value) {
    order.value = null
    error.value = ''
    loading.value = false
    await fetchPickInvoices()
    return
  }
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

// Picking an order (or going back to the picker) changes only the query, so
// the page is reused — reload for the new order instead of relying on a remount.
watch(orderId, () => {
  form.invoice_id = route.query.invoice_id ? String(route.query.invoice_id) : ''
  form.amount = ''
  fetchOrder()
})

</script>

<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">
    <NuxtLink
:to="back.to"
      class="inline-flex items-center gap-2 text-[13px] mb-8 max-md:mb-5 max-md:py-1.5 transition-opacity hover:opacity-70 max-md:active:opacity-60" :style="{ color: 'var(--color-text-secondary)' }">
      <UIcon name="i-lucide-arrow-left" class="size-4" /> {{ back.label }}
    </NuxtLink>

    <!-- Nothing chosen yet: an invoice payment, or a standalone expense. -->
    <template v-if="!orderId">
      <h1 class="text-[24px] font-bold tracking-tight mb-1" style="color: var(--color-text);">Record payment</h1>
      <p class="text-[14px] mb-6" style="color: var(--color-text-secondary);">What are you recording?</p>

      <div>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-2 mb-6" role="group" aria-label="What are you recording?">
          <button
            v-for="k in kinds" :key="k.value"
            type="button" class="kind-tile" :class="{ 'is-on': kind === k.value }"
            :aria-pressed="kind === k.value" @click="kind = k.value">
            <UIcon :name="k.icon" class="size-5 shrink-0" />
            <span class="min-w-0">
              <span class="block text-[13px] font-semibold">{{ k.label }}</span>
              <span class="kind-hint block text-[11px] mt-0.5">{{ k.hint }}</span>
            </span>
          </button>
        </div>

        <!-- Invoice payment: pick the open invoice it pays. -->
        <template v-if="kind === 'invoice'">
          <label class="relative block mb-4 md:max-w-md">
            <span class="sr-only">Search open invoices</span>
            <UIcon name="i-lucide-search" class="size-4 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" style="color: var(--color-text-tertiary);" />
            <input v-model="pickSearch" type="search" placeholder="Search by client, email or invoice number…" class="contact-input w-full pl-10!">
          </label>

          <p v-if="pickError" class="text-[13px]" style="color: var(--color-danger);">{{ pickError }}</p>
          <div v-else-if="pickLoading && !pickInvoices.length" class="text-center py-16" style="color: var(--color-text-secondary);">Loading invoices…</div>

          <div
            v-else-if="!pickInvoices.length" class="rounded-2xl border p-10 text-center"
            :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }">
            <UIcon name="i-lucide-circle-check" class="size-8 mb-3 mx-auto" :style="{ color: 'var(--color-text-tertiary)' }" />
            <p v-if="pickSearch.trim()" class="text-[14px] font-medium" :style="{ color: 'var(--color-text)' }">No open invoices match “{{ pickSearch.trim() }}”</p>
            <template v-else>
              <p class="text-[14px] font-medium mb-1" :style="{ color: 'var(--color-text)' }">No open invoices</p>
              <p class="text-[12px]" :style="{ color: 'var(--color-text-secondary)' }">
                Every issued invoice is paid. See <NuxtLink to="/admin/invoices" class="underline" :style="{ color: 'var(--color-accent)' }">all invoices</NuxtLink>.
              </p>
            </template>
          </div>

          <template v-else>
            <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-2" :class="{ 'opacity-60': pickLoading }">
              <NuxtLink
                v-for="i in pickInvoices" :key="i.id"
                :to="{ path: '/admin/payments/new', query: { order_id: i.order_id, invoice_id: i.id, from: 'pick' } }"
                class="flex items-center justify-between gap-3 rounded-xl border px-4 py-3 min-h-14 transition-colors hover:bg-(--color-bg-secondary) active:bg-(--color-bg-secondary)"
                :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-elevated)' }">
                <div class="min-w-0">
                  <p class="text-[13px] font-medium truncate" :style="{ color: 'var(--color-text)' }">{{ i.name ?? '—' }}</p>
                  <p class="font-mono text-[11px] break-all" :style="{ color: 'var(--color-accent)' }">{{ i.invoice_number }}</p>
                  <p class="text-[11px] mt-0.5" :style="{ color: i.is_overdue ? 'var(--color-danger)' : 'var(--color-text-tertiary)' }">{{ dueLine(i) }}</p>
                </div>
                <div class="flex items-center gap-2 shrink-0 text-right">
                  <div>
                    <p class="text-[13px] font-semibold tabular-nums" :style="{ color: 'var(--color-text)' }">{{ formatMyr(outstanding(i)) }}</p>
                    <p class="text-[11px] tabular-nums" :style="{ color: 'var(--color-text-tertiary)' }">
                      {{ Number(i.amount_paid ?? 0) > 0 ? `left of ${formatMyr(i.amount_total)}` : 'to pay' }}
                    </p>
                  </div>
                  <UIcon name="i-lucide-chevron-right" class="size-4" :style="{ color: 'var(--color-text-tertiary)' }" />
                </div>
              </NuxtLink>
            </div>
            <p v-if="pickTotal > pickInvoices.length" class="mt-3 text-[11px]" style="color: var(--color-text-tertiary);">
              Showing {{ pickInvoices.length }} of {{ pickTotal }} open invoices — search to find another.
            </p>
          </template>
        </template>

        <!-- Expense: the Spending ledger's form, then on to the ledger. -->
        <div
          v-else-if="kind === 'expense'" class="rounded-2xl border p-6 max-md:p-5"
          :style="{ background: 'var(--color-bg-elevated)', borderColor: 'var(--color-border)' }">
          <p class="text-[12px] mb-5" style="color: var(--color-text-secondary);">A company expense — not tied to any client or invoice. It goes to the Spending ledger.</p>
          <AdminExpenseForm @recorded="navigateTo('/admin/spending')" />
        </div>

        <!-- Team: Payroll's one-time payout, then on to Payroll. -->
        <div
          v-else class="rounded-2xl border p-6 max-md:p-5"
          :style="{ background: 'var(--color-bg-elevated)', borderColor: 'var(--color-border)' }">
          <p class="text-[12px] mb-5" style="color: var(--color-text-secondary);">A bonus or ad-hoc payout to a teammate, or a collaborator's payment on agreed terms — not monthly salary. It goes to the Payroll ledger.</p>
          <p v-if="rosterState === 'loading' || rosterState === 'idle'" class="text-[13px] py-6 text-center" style="color: var(--color-text-secondary);">Loading the team…</p>
          <p v-else-if="rosterState === 'forbidden'" class="text-[13px]" style="color: var(--color-text-secondary);">Only the founder can record team payments.</p>
          <p v-else-if="rosterState === 'error'" class="text-[13px]" style="color: var(--color-danger);">
            Failed to load the team. <button type="button" class="underline" @click="loadRoster">Try again</button>
          </p>
          <p v-else-if="!roster.length" class="text-[13px]" style="color: var(--color-text-secondary);">
            No teammates or collaborators yet — add one on <NuxtLink to="/admin/users" class="underline" :style="{ color: 'var(--color-accent)' }">Users</NuxtLink>.
          </p>
          <AdminTeamPaymentForm v-else :roster="roster" @recorded="navigateTo('/admin/payroll')" />
        </div>
      </div>
    </template>

    <div v-else-if="loading" class="text-center py-16" style="color: var(--color-text-secondary);">Loading…</div>
    <p v-else-if="error" class="text-[13px]" style="color: var(--color-danger);">{{ error }}</p>

    <template v-else-if="order">
      <h1 class="text-[24px] font-bold tracking-tight mb-1" style="color: var(--color-text);">Record payment</h1>
      <!-- Opened for one invoice (the picker, or an invoice's shortcut): name the invoice, not the order. -->
      <p v-if="forInvoice" class="text-[14px] mb-8 max-md:mb-6" style="color: var(--color-text-secondary);">
        For invoice <span class="font-mono" style="color: var(--color-accent);">{{ forInvoice.number }}</span> · {{ order.name ?? '—' }}
        <span v-if="outstanding(forInvoice) > 0"> · {{ formatMyr(outstanding(forInvoice)) }} to pay</span>
      </p>
      <p v-else class="text-[14px] mb-8 max-md:mb-6" style="color: var(--color-text-secondary);">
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
/* The two "what are you recording?" choices — the selected one takes the accent. */
.kind-tile {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 60px;
  padding: 12px 14px;
  border: 1px solid var(--color-border);
  border-radius: 14px;
  background: var(--color-bg-elevated);
  color: var(--color-text-secondary);
  text-align: left;
  transition: border-color 0.15s ease, background 0.15s ease, color 0.15s ease;
}
.kind-tile:hover {
  border-color: var(--color-border-strong);
  color: var(--color-text);
}
.kind-tile.is-on {
  border-color: var(--color-accent);
  background: var(--color-accent-soft);
  color: var(--color-accent);
}
.kind-hint {
  color: var(--color-text-tertiary);
}
.kind-tile.is-on .kind-hint {
  color: inherit;
  opacity: 0.8;
}
@media (prefers-reduced-motion: reduce) {
  .kind-tile { transition: none; }
}
/* Mobile: ≥16px form text stops iOS Safari zooming the page on focus. */
@media (max-width: 767.98px) {
  input:not([type='checkbox'], [type='radio'], [type='range'], [type='color'], [type='file']),
  :deep(input:not([type='checkbox'], [type='radio'], [type='range'], [type='color'], [type='file'])) { font-size: 16px; }
}
</style>
