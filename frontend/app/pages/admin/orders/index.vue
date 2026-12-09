<script setup lang="ts">
import { formatMyr } from '~/utils/money'
definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

// One rendered list per viewport: table and mobile cards used to BOTH mount
// (CSS-hidden), doubling row DOM. No SSR mismatch: these branches render only
// after the client-side fetch resolves (SSR always shows the loading state).
const isDesktop = useMediaQuery('(min-width: 768px)')

const { apiFetch } = useAdminAuth()

interface Order {
  id: number
  order_number: string
  quotation_id: number
  reference_code: string | null
  package_key: string | null
  name: string | null
  email: string | null
  value_min_myr: string
  value_max_myr: string
  final_amount_myr: string
  amount_paid_myr: string
  remaining_myr: number
  payment_status: 'unpaid' | 'deposit_paid' | 'paid'
  status: string
  started_at: string | null
  delivered_at: string | null
  completed_at: string | null
  due_at: string | null
  created_at: string
}

const orders = ref<Order[]>([])
const meta = ref<{ current_page: number; last_page: number; total: number } | null>(null)
const loading = ref(true)
const error = ref('')

const filters = reactive({
  search: '',
  status: '',
  page: 1,
})

const statusOptions = [
  { value: '', label: 'All' },
  { value: 'pending', label: 'Pending' },
  { value: 'in_progress', label: 'In progress' },
  { value: 'delivered', label: 'Delivered' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
]

async function fetchOrders() {
  loading.value = true
  error.value = ''
  try {
    const params = new URLSearchParams()
    if (filters.search) params.set('search', filters.search)
    if (filters.status) params.set('status', filters.status)
    params.set('page', String(filters.page))

    const res = await apiFetch<{ data: Order[]; meta: any }>(`/api/v1/admin/orders?${params}`)
    orders.value = res.data
    meta.value = res.meta
  }
  catch {
    error.value = 'Failed to load orders. Check your session.'
  }
  finally {
    loading.value = false
  }
}

onMounted(fetchOrders)

let searchTimer: ReturnType<typeof setTimeout>
watch(() => filters.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { filters.page = 1; fetchOrders() }, 400)
})

watch(() => filters.status, () => {
  if (filters.page !== 1) filters.page = 1
  else fetchOrders()
})
watch(() => filters.page, () => fetchOrders())

function fmtDate(iso: string | null) {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' })
}

// Past its expected completion and still open → overdue (an SLA breach).
function isOverdue(o: Order) {
  if (!o.due_at || o.status === 'completed' || o.status === 'cancelled') return false
  const due = new Date(o.due_at)
  due.setHours(23, 59, 59, 999)
  return due.getTime() < Date.now()
}
</script>

<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">

    <div class="flex items-center justify-between mb-6 md:mb-8 flex-wrap gap-4">
      <div>
        <h1 class="text-[24px] md:text-[28px] font-bold tracking-tight" style="color: var(--color-text);">Orders</h1>
        <p class="text-[14px] mt-1" style="color: var(--color-text-secondary);">Accepted quotations turned into active engagements.</p>
      </div>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-6">
      <AdminExpandingSearch v-model="filters.search" placeholder="Search by name, email, order or reference…" />
      <AdminStatusFilter v-model="filters.status" :options="statusOptions" :total="meta?.total ?? null" class="ml-auto max-md:hidden" />
      <AdminFilterSheet :active-count="filters.status ? 1 : 0" :total="meta?.total ?? null" @clear="filters.status = ''">
        <AdminFilterPills v-model="filters.status" label="Status" :options="statusOptions" />
      </AdminFilterSheet>
    </div>

    <p v-if="error" class="mb-6 text-[13px]" style="color: var(--color-danger);">{{ error }}</p>

    <div v-if="loading" class="text-center py-16" style="color: var(--color-text-secondary);">Loading orders…</div>

    <div
v-else-if="!orders.length" class="rounded-2xl border p-12 text-center"
      :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }">
      <UIcon name="i-lucide-package" class="size-8 mb-3 mx-auto" :style="{ color: 'var(--color-text-tertiary)' }" />
      <p class="text-[14px] font-medium mb-1" :style="{ color: 'var(--color-text)' }">No orders yet</p>
      <p class="text-[12px]" :style="{ color: 'var(--color-text-secondary)' }">
        Accept a quotation from the <NuxtLink to="/admin/quotations" class="underline" :style="{ color: 'var(--color-accent)' }">Quotations</NuxtLink> page to start tracking it here.
      </p>
    </div>

    <div v-else-if="isDesktop" class="admin-table-card">
      <div class="overflow-x-auto">
      <table class="w-full text-left">
        <thead>
          <tr>
            <th
v-for="h in ['Order', 'Client', 'Value', 'Status', 'Due', 'Started', 'Created']" :key="h"
              class="px-4 py-3 text-[11px] font-semibold uppercase tracking-wider" style="color: var(--color-text-tertiary);">
              {{ h }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
v-for="o in orders" :key="o.id"
            class="admin-table-row"
            @click="navigateTo(`/admin/orders/${o.id}`)">
            <td class="px-4 py-3.5">
              <p class="font-mono text-[12px] font-medium" :style="{ color: 'var(--color-accent)' }">{{ o.order_number }}</p>
              <p v-if="o.reference_code" class="font-mono text-[10px]" :style="{ color: 'var(--color-text-tertiary)' }">from {{ o.reference_code }}</p>
            </td>
            <td class="px-4 py-3.5">
              <p class="text-[13px] font-medium" :style="{ color: 'var(--color-text)' }">{{ o.name ?? '—' }}</p>
              <p class="text-[11px]" :style="{ color: 'var(--color-text-tertiary)' }">{{ o.email ?? '' }}</p>
            </td>
            <td class="px-4 py-3.5">
              <p class="text-[13px] font-semibold" :style="{ color: 'var(--color-text)' }">
                {{ formatMyr(o.final_amount_myr) }}
              </p>
              <p class="text-[11px]" :style="{ color: Number(o.remaining_myr) > 0 ? 'var(--color-text-secondary)' : 'var(--color-success)' }">
                {{ Number(o.remaining_myr) > 0 ? `${formatMyr(o.remaining_myr)} remaining` : 'Paid in full' }}
              </p>
            </td>
            <td class="px-4 py-3.5">
              <AdminStatusPill :status="o.status" />
            </td>
            <td class="px-4 py-3.5">
              <p class="text-[12px]" :style="{ color: isOverdue(o) ? 'var(--color-danger)' : 'var(--color-text-secondary)' }">
                {{ fmtDate(o.due_at) }}
              </p>
              <p v-if="isOverdue(o)" class="text-[10px] font-semibold" :style="{ color: 'var(--color-danger)' }">Overdue</p>
            </td>
            <td class="px-4 py-3.5 text-[12px]" :style="{ color: 'var(--color-text-secondary)' }">
              {{ fmtDate(o.started_at) }}
            </td>
            <td class="px-4 py-3.5 text-[12px]" :style="{ color: 'var(--color-text-secondary)' }">
              {{ fmtDate(o.created_at) }}
            </td>
          </tr>
        </tbody>
      </table>
      </div>
    </div>

    <!-- Mobile: cards -->
    <div v-if="!isDesktop && orders.length" class="space-y-2.5">
      <button
        v-for="o in orders"
        :key="o.id"
        type="button"
        class="w-full text-left rounded-xl border p-4 transition-colors hover:bg-(--color-bg-secondary) active:bg-(--color-bg-secondary)"
        :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }"
        @click="navigateTo(`/admin/orders/${o.id}`)"
      >
        <div class="flex items-start justify-between gap-3 mb-2">
          <div class="min-w-0">
            <p class="font-mono text-[12px] font-medium break-all" :style="{ color: 'var(--color-accent)' }">{{ o.order_number }}</p>
            <p v-if="o.reference_code" class="font-mono text-[11px] break-all" :style="{ color: 'var(--color-text-tertiary)' }">from {{ o.reference_code }}</p>
          </div>
          <AdminStatusPill :status="o.status" class="shrink-0" />
        </div>
        <p class="text-[13px] font-medium leading-tight" :style="{ color: 'var(--color-text)' }">{{ o.name ?? '—' }}</p>
        <p class="text-[11px] mb-3 truncate" :style="{ color: 'var(--color-text-tertiary)' }">{{ o.email ?? '' }}</p>
        <div class="pt-2 border-t space-y-1" :style="{ borderColor: 'var(--color-border)' }">
          <div class="flex items-center justify-between gap-3">
            <p class="text-[13px] font-semibold tabular-nums" :style="{ color: 'var(--color-text)' }">
              {{ formatMyr(o.final_amount_myr) }}
            </p>
            <p class="text-[11px] text-right" :style="{ color: Number(o.remaining_myr) > 0 ? 'var(--color-text-secondary)' : 'var(--color-success)' }">
              {{ Number(o.remaining_myr) > 0 ? `${formatMyr(o.remaining_myr)} remaining` : 'Paid in full' }}
            </p>
          </div>
          <div class="flex items-center justify-between flex-wrap gap-x-3 gap-y-0.5 text-[11px]" :style="{ color: 'var(--color-text-secondary)' }">
            <span :style="{ color: isOverdue(o) ? 'var(--color-danger)' : 'var(--color-text-secondary)' }">
              Due {{ fmtDate(o.due_at) }}<span v-if="isOverdue(o)" class="font-semibold"> · Overdue</span>
            </span>
            <span>Started {{ fmtDate(o.started_at) }}</span>
          </div>
        </div>
      </button>
    </div>

    <div v-if="meta && meta.last_page > 1" class="flex items-center justify-center gap-2 mt-6">
      <button :disabled="filters.page <= 1" class="btn-pill btn-pill-ghost text-[12px]" @click="filters.page--">← Prev</button>
      <span class="text-[13px]" style="color: var(--color-text-secondary);">{{ filters.page }} / {{ meta.last_page }}</span>
      <button :disabled="filters.page >= meta.last_page" class="btn-pill btn-pill-ghost text-[12px]" @click="filters.page++">Next →</button>
    </div>
  </div>
</template>
