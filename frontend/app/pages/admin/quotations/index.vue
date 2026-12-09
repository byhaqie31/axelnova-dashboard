<script setup lang="ts">
import { formatMyrRange } from '~/utils/money'
definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

const { apiFetch } = useAdminAuth()
const { config, loadConfig } = usePricingEngine()
const route = useRoute()

// Resolve a package slug → its human name from the pricing config.
function packageName(key: string | null): string | null {
  if (!key || !config.value) return null
  for (const c of config.value.categories) {
    const p = c.packages.find(p => p.key === key)
    if (p) return p.name
  }
  return null
}

// One row per quotation FAMILY (however many revisions it has).
interface Quotation {
  id: number
  reference_code: string
  /** "AXNQ-2026-0017 · R2" — the revision the family currently presents. */
  display_reference: string
  /** A newer revision in progress (draft / sent), e.g. R3 draft on an accepted R2. */
  open_revision: { number: number, status: string } | null
  name: string
  email: string
  company: string | null
  package_key: string | null
  // Non-catalog quotes (bespoke / detailed) carry a derived Custom descriptor.
  custom_package: { label: string, via_connector: boolean } | null
  estimate_min_myr: string
  estimate_max_myr: string
  estimate_eta_value: number
  estimate_eta_unit: 'hour' | 'day' | 'week' | 'month'
  status: string
  submitted_at: string
}

const quotations = ref<Quotation[]>([])
const meta = ref<{ current_page: number; last_page: number; total: number } | null>(null)
const loading = ref(true)
const error = ref('')

const filters = reactive({
  search: '',
  // Multi-select status filter; [] means "All" (show everything, incl. accepted).
  // Honour a ?status=draft,sent deep link (e.g. the dashboard "Draft quotations"
  // tile); otherwise default to the working set you act on day-to-day.
  statuses: typeof route.query.status === 'string' && route.query.status
    ? route.query.status.split(',').filter(Boolean)
    : ['draft', 'sent'],
  // "Revised after acceptance" — families whose accepted terms were revised.
  revised: route.query.revised === '1',
  page: 1,
})

// Options match the quotation enum (draft → sent → accepted, plus rejected /
// expired). The filter renders its own "All" row, so there's no empty option here;
// "All" maps to ?include_accepted=1 (accepted quotes otherwise live on Orders).
const statusOptions = [
  { value: 'draft', label: 'Draft' },
  { value: 'sent', label: 'Sent' },
  { value: 'accepted', label: 'Accepted' },
  { value: 'rejected', label: 'Rejected' },
  { value: 'expired', label: 'Expired' },
]

async function fetchQuotations() {
  loading.value = true
  error.value = ''
  try {
    const params = new URLSearchParams()
    if (filters.search) params.set('search', filters.search)
    if (filters.statuses.length) params.set('status', filters.statuses.join(','))
    else params.set('include_accepted', '1') // "All" — surface accepted (they live on Orders)
    if (filters.revised) params.set('revised', '1')
    params.set('page', String(filters.page))

    const res = await apiFetch<{ data: Quotation[]; meta: any }>(`/api/v1/admin/quotations?${params}`)
    quotations.value = res.data
    meta.value = res.meta
  }
  catch {
    error.value = 'Failed to load quotations. Check your session.'
  }
  finally {
    loading.value = false
  }
}

onMounted(() => {
  fetchQuotations()
  loadConfig()
})

let searchTimer: ReturnType<typeof setTimeout>
watch(() => filters.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { filters.page = 1; fetchQuotations() }, 400)
})

watch(() => [filters.statuses, filters.revised], () => {
  if (filters.page !== 1) filters.page = 1
  else fetchQuotations()
}, { deep: true })

// The revised filter is about accepted quotes, so it opens the full status set.
function toggleRevised() {
  filters.revised = !filters.revised
  if (filters.revised) filters.statuses = []
}
// Phone filter sheet's reset: every status, no revision filter.
function clearFilters() {
  filters.statuses = []
  filters.revised = false
}
watch(() => filters.page, () => fetchQuotations())

function fmtDate(iso: string) {
  return new Date(iso).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' })
}

// Soft-delete flow (shared composable) — confirm dialog, 409 order-attached block,
// linked-record cleanup. Row clicks navigate, so the trigger uses @click.stop.
const {
  target: deleteTarget,
  blocked: deleteBlocked,
  deleting,
  open: openDelete,
  close: closeDelete,
  confirm: confirmDelete,
} = useQuotationDelete(() => fetchQuotations())

// New quotations always start standard; the builder upgrades to the detailed
// proposal layout in place via its "Expand to detailed" action.
</script>

<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">

    <!-- Header -->
    <div class="flex items-center justify-between mb-6 md:mb-8 flex-wrap gap-4">
      <div>
        <h1 class="text-[24px] md:text-[28px] font-bold tracking-tight" style="color: var(--color-text);">Quotations</h1>
        <p class="text-[14px] mt-1" style="color: var(--color-text-secondary);">Drafts you're building plus quotes you've sent. Accepted quotations move to <NuxtLink to="/admin/orders" class="underline" :style="{ color: 'var(--color-accent)' }">Orders</NuxtLink>.</p>
      </div>
      <div class="flex items-center gap-3 max-md:w-full">
        <NuxtLink to="/admin/quotations/new" class="btn-pill btn-pill-accent text-[12px] inline-flex items-center gap-1.5 max-md:w-full">
          <UIcon name="i-lucide-plus" class="size-3.5" />
          New quotation
        </NuxtLink>
      </div>
    </div>

    <!-- Filters -->
    <div class="flex flex-wrap items-center gap-3 mb-6">
      <AdminExpandingSearch v-model="filters.search" placeholder="Search by name, email, reference…" />
      <button
        type="button" :aria-pressed="filters.revised"
        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-[12px] font-medium transition-colors max-md:hidden"
        :style="filters.revised
          ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }
          : { borderColor: 'var(--color-border)', color: 'var(--color-text-secondary)' }"
        @click="toggleRevised">
        <UIcon name="i-lucide-git-branch" class="size-3.5" /> Revised after acceptance
      </button>
      <AdminStatusFilter v-model="filters.statuses" :options="statusOptions" multiple :total="meta?.total ?? null" class="ml-auto max-md:hidden" />
      <AdminFilterSheet :active-count="(filters.statuses.length ? 1 : 0) + (filters.revised ? 1 : 0)" :total="meta?.total ?? null" @clear="clearFilters">
        <AdminFilterPills v-model="filters.statuses" label="Status" :options="statusOptions" multiple />
        <div role="group" aria-label="Revisions">
          <p class="text-[11px] font-medium uppercase tracking-wide mb-1.5" style="color: var(--color-text-tertiary);">Revisions</p>
          <button
            type="button" class="standard-pill inline-flex items-center gap-1.5 py-2! px-3.5!" :aria-pressed="filters.revised"
            :style="filters.revised ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : {}"
            @click="toggleRevised">
            <UIcon name="i-lucide-git-branch" class="size-3.5" /> Revised after acceptance
          </button>
        </div>
      </AdminFilterSheet>
    </div>

    <p v-if="error" class="mb-6 text-[13px]" style="color: var(--color-danger);">{{ error }}</p>

    <div v-if="loading" class="text-center py-16" style="color: var(--color-text-secondary);">Loading quotations…</div>

    <div v-else-if="!quotations.length" class="text-center py-16" style="color: var(--color-text-secondary);">
      No quotations found.
    </div>

    <div v-else class="hidden md:block admin-table-card">
      <div class="overflow-x-auto">
      <table class="w-full text-left">
        <thead>
          <tr>
            <th
v-for="h in ['Reference', 'Name', 'Package', 'Estimate', 'Status', 'Submitted', 'Actions']" :key="h"
              class="px-4 py-3 text-[11px] font-semibold uppercase tracking-wider" style="color: var(--color-text-tertiary);">
              {{ h }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
v-for="q in quotations" :key="q.id"
            class="admin-table-row"
            @click="navigateTo(`/admin/quotations/${q.id}`)">
            <td class="px-4 py-3.5">
              <span class="font-mono text-[12px] font-medium whitespace-nowrap" style="color: var(--color-accent);">{{ q.display_reference }}</span>
              <span
                v-if="q.open_revision" class="block w-max mt-1 rounded-full px-1.5 py-0.5 text-[10px] font-medium"
                :style="{ background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }">R{{ q.open_revision.number }} {{ q.open_revision.status }}</span>
            </td>
            <td class="px-4 py-3.5">
              <p class="text-[13px] font-medium" style="color: var(--color-text);">{{ q.name }}</p>
              <p class="text-[11px]" style="color: var(--color-text-tertiary);">{{ q.email }}</p>
            </td>
            <td class="px-4 py-3.5">
              <template v-if="q.custom_package">
                <p class="text-[13px] font-medium" style="color: var(--color-text);">{{ q.custom_package.label }}</p>
                <span
                  class="inline-flex items-center gap-1 mt-0.5 rounded-full px-1.5 py-0.5 text-[10px] font-medium"
                  :style="q.custom_package.via_connector
                    ? { background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }
                    : { background: 'var(--color-bg-secondary)', color: 'var(--color-text-secondary)' }">
                  <UIcon :name="q.custom_package.via_connector ? 'i-lucide-bot' : 'i-lucide-shapes'" class="size-3" />
                  {{ q.custom_package.via_connector ? 'Custom · Axelnova MCP' : 'Custom' }}
                </span>
              </template>
              <template v-else-if="packageName(q.package_key)">
                <p class="text-[13px] font-medium" style="color: var(--color-text);">{{ packageName(q.package_key) }}</p>
                <p class="text-[11px] font-mono" style="color: var(--color-text-tertiary);">{{ q.package_key }}</p>
              </template>
              <span v-else class="text-[12px] font-mono" style="color: var(--color-text-secondary);">{{ q.package_key ?? '—' }}</span>
            </td>
            <td class="px-4 py-3.5">
              <p class="text-[13px] font-semibold" style="color: var(--color-text);">
                {{ formatMyrRange(q.estimate_min_myr, q.estimate_max_myr) }}
              </p>
            </td>
            <td class="px-4 py-3.5">
              <AdminStatusPill :status="q.status" />
            </td>
            <td class="px-4 py-3.5 text-[12px]" style="color: var(--color-text-secondary);">
              {{ fmtDate(q.submitted_at) }}
            </td>
            <td class="px-4 py-3.5" @click.stop>
              <button type="button" class="btn-table-action is-danger" aria-label="Delete quotation" @click.stop="openDelete(q)">
                <UIcon name="i-lucide-trash-2" class="size-3.5" />Delete
              </button>
            </td>
          </tr>
        </tbody>
      </table>
      </div>
    </div>

    <!-- Mobile: cards -->
    <div v-if="quotations.length" class="md:hidden space-y-2.5">
      <button
        v-for="q in quotations"
        :key="q.id"
        type="button"
        class="w-full text-left rounded-xl border p-4 transition-colors hover:bg-(--color-bg-secondary) active:bg-(--color-bg-secondary)"
        :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }"
        @click="navigateTo(`/admin/quotations/${q.id}`)"
      >
        <div class="flex items-start justify-between gap-3 mb-2">
          <span class="font-mono text-[12px] font-medium min-w-0 break-all" :style="{ color: 'var(--color-accent)' }">
            {{ q.display_reference }}
            <span
              v-if="q.open_revision" class="ml-1 rounded-full px-1.5 py-0.5 text-[10px] font-sans font-medium"
              :style="{ background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }">R{{ q.open_revision.number }} {{ q.open_revision.status }}</span>
          </span>
          <AdminStatusPill :status="q.status" class="shrink-0" />
        </div>
        <p class="text-[13px] font-medium leading-tight" :style="{ color: 'var(--color-text)' }">{{ q.name }}</p>
        <p class="text-[11px] mb-3 truncate" :style="{ color: 'var(--color-text-tertiary)' }">{{ q.email }}</p>
        <div class="pt-2 border-t space-y-1" :style="{ borderColor: 'var(--color-border)' }">
          <div class="flex items-center justify-between gap-3">
            <p class="text-[13px] font-semibold tabular-nums shrink-0" :style="{ color: 'var(--color-text)' }">
              {{ formatMyrRange(q.estimate_min_myr, q.estimate_max_myr) }}
            </p>
            <p class="text-[11px] text-right min-w-0 break-words" :style="{ color: 'var(--color-text-tertiary)' }">
              <template v-if="q.custom_package">
                <span class="block font-medium" :style="{ color: 'var(--color-text-secondary)' }">{{ q.custom_package.label }}</span>
                <span :style="{ color: q.custom_package.via_connector ? 'var(--color-accent)' : 'var(--color-text-tertiary)' }">{{ q.custom_package.via_connector ? 'Custom · Axelnova MCP' : 'Custom' }}</span>
              </template>
              <template v-else>
                <span v-if="packageName(q.package_key)" class="block font-medium" :style="{ color: 'var(--color-text-secondary)' }">{{ packageName(q.package_key) }}</span>
                <span class="font-mono break-all">{{ q.package_key ?? '—' }}</span>
              </template>
            </p>
          </div>
          <p class="text-[11px]" :style="{ color: 'var(--color-text-secondary)' }">Submitted {{ fmtDate(q.submitted_at) }}</p>
        </div>
      </button>
    </div>

    <div v-if="meta && meta.last_page > 1" class="flex items-center justify-center gap-2 mt-6">
      <button :disabled="filters.page <= 1" class="btn-pill btn-pill-ghost text-[12px]" @click="filters.page--">← Prev</button>
      <span class="text-[13px]" style="color: var(--color-text-secondary);">{{ filters.page }} / {{ meta.last_page }}</span>
      <button :disabled="filters.page >= meta.last_page" class="btn-pill btn-pill-ghost text-[12px]" @click="filters.page++">Next →</button>
    </div>

    <!-- Delete confirmation — shared dialog (soft delete, or the order-attached block). -->
    <AdminQuotationDeleteDialog
      :target="deleteTarget" :blocked="deleteBlocked" :deleting="deleting"
      @cancel="closeDelete" @confirm="confirmDelete" />

  </div>
</template>
