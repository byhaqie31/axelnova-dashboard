<script setup lang="ts">
import { formatMyr } from '~/utils/money'
// One teammate's payroll detail — full payslip history with yearly totals.
// Pick a year: the tiles show that year's paid / pending / allowance / extras,
// and the list is that year's slips month-by-month with Settle. Founder-only.
definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

const route = useRoute()
const { apiFetch } = useAdminAuth()
const toast = useAdminToast()

function errMessage(e: unknown): string | undefined {
  return (e as { data?: { message?: string } } | null)?.data?.message
}

interface UserInfo {
  id: number
  name: string
  role: string
  deactivated: boolean
  monthly_allowance_myr: number | null
  // Collaborators: paid on agreed terms (one-offs only) — no allowance.
  collaborator?: boolean
  agreed_terms?: string | null
}
interface YearSummary {
  count: number
  gross_total_myr: number
  paid_total_myr: number
  pending_total_myr: number
  allowance_total_myr: number
  extras_total_myr: number
  discretionary_total_myr: number
}
interface PayrollEntry {
  id: number
  kind: 'monthly' | 'one_time'
  one_time_type: string | null
  period_label: string
  allowance_snapshot_myr: number | null
  task_extras_myr: number
  discretionary_myr: number
  gross_myr: number
  legacy: boolean
  settled: boolean
  paid_at: string | null
  method: string | null
  note: string | null
  tasks: { id: number, title: string, pay_amount_myr: number | null }[]
}

const oneTimeTypeLabels: Record<string, string> = {
  collaboration: 'Project collaboration',
  signing: 'Signing bonus',
  festive: 'Festive bonus',
  performance: 'Performance bonus',
  spot: 'Spot bonus',
  other: 'One-time payment',
}
function entryLabel(e: PayrollEntry) {
  if (e.kind === 'one_time') return oneTimeTypeLabels[e.one_time_type ?? 'other'] ?? 'One-time payment'
  return fmtMonth(e.period_label)
}
// A one-off's breakdown. A task-only one-off (a task's Mark paid records a
// Project collaboration with no bonus) reads as task pay + the task names,
// never "Bonus RM 0".
function oneTimeBreakdown(e: PayrollEntry): string {
  const names = e.tasks.map(t => t.title).join(', ')
  if (!e.discretionary_myr && e.task_extras_myr) return `Task pay ${fmtMyr(e.task_extras_myr)}${names ? ` · ${names}` : ''}`
  return `Bonus ${fmtMyr(e.discretionary_myr)}${e.task_extras_myr ? ` · Extras ${fmtMyr(e.task_extras_myr)} (${e.tasks.length})` : ''}`
}
interface Detail {
  user: UserInfo
  years: number[]
  summary_by_year: Record<string, YearSummary>
  entries: PayrollEntry[]
}

const detail = ref<Detail | null>(null)
const loading = ref(true)
const error = ref('')
const selectedYear = ref(new Date().getFullYear())

useHead(() => ({ title: detail.value ? `${detail.value.user.name} — Payroll` : 'Payroll' }))

async function fetchDetail() {
  loading.value = true
  error.value = ''
  try {
    const d = await apiFetch<Detail>(`/api/v1/admin/payroll/user/${route.params.user}`)
    detail.value = d
    const thisYear = new Date().getFullYear()
    selectedYear.value = d.years.includes(thisYear) ? thisYear : (d.years[0] ?? thisYear)
  }
  catch (e: unknown) {
    const status = (e as { status?: number } | null)?.status
    if (status === 403) error.value = 'Founder only.'
    else if (status === 404) error.value = 'Teammate not found.'
    else error.value = 'Failed to load payroll. Check your session.'
  }
  finally {
    loading.value = false
  }
}
onMounted(fetchDetail)

const yearItems = computed(() => (detail.value?.years ?? []).map(y => ({ label: String(y), value: y })))
const yearSummary = computed<YearSummary | null>(() =>
  detail.value?.summary_by_year[String(selectedYear.value)] ?? null)
const entriesForYear = computed(() =>
  (detail.value?.entries ?? []).filter(e => e.period_label.startsWith(String(selectedYear.value))))

const tiles = computed(() => {
  const s = yearSummary.value
  const base = [
    { key: 'paid', label: 'Paid', value: fmtMyr(s?.paid_total_myr ?? 0), fg: 'var(--color-success)', bg: 'var(--status-succeeded-bg)' },
    { key: 'pending', label: 'Pending', value: fmtMyr(s?.pending_total_myr ?? 0), fg: 'var(--color-warning)', bg: 'var(--status-refunded-bg)' },
    // A collaborator never has an allowance — the tile would only ever read RM 0.
    ...(detail.value?.user.collaborator ? [] : [{ key: 'allowance', label: 'Allowance', value: fmtMyr(s?.allowance_total_myr ?? 0), fg: 'var(--color-accent)', bg: 'var(--color-accent-soft)' }]),
    { key: 'extras', label: 'Task extras', value: fmtMyr(s?.extras_total_myr ?? 0), fg: 'var(--color-accent)', bg: 'var(--color-accent-soft)' },
  ]
  // Only surface the one-time tile in years that actually have one-off pay.
  if ((s?.discretionary_total_myr ?? 0) > 0) {
    base.push({ key: 'onetime', label: 'One-time', value: fmtMyr(s?.discretionary_total_myr ?? 0), fg: 'var(--color-accent)', bg: 'var(--color-accent-soft)' })
  }
  return base
})

// ── Settle ─────────────────────────────────────────────────────────────────
const methodOptions = [
  { value: 'bank_transfer', label: 'Bank transfer' },
  { value: 'duitnow', label: 'DuitNow' },
  { value: 'cash', label: 'Cash' },
  { value: 'other', label: 'Other' },
]
const pendingSettle = ref<PayrollEntry | null>(null)
const settleMethod = ref('bank_transfer')
const settling = ref(false)

function openSettle(entry: PayrollEntry) {
  pendingSettle.value = entry
  settleMethod.value = entry.method ?? 'bank_transfer'
}
async function confirmSettle() {
  const entry = pendingSettle.value
  if (!entry || settling.value) return
  settling.value = true
  try {
    await apiFetch(`/api/v1/admin/payroll/${entry.id}/settle`, { method: 'POST', body: { method: settleMethod.value } })
    toast.success('Payslip settled', `${entryLabel(entry)} marked paid.`)
    pendingSettle.value = null
    await fetchDetail()
  }
  catch (e) {
    toast.error('Couldn’t settle the payslip', errMessage(e) ?? 'Please try again.')
    pendingSettle.value = null
  }
  finally {
    settling.value = false
  }
}
onKeyStroke('Escape', () => {
  if (pendingSettle.value) pendingSettle.value = null
})

function fmtDate(iso: string | null) {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' })
}
function fmtMonth(period: string) {
  const [y, m] = period.split('-')
  const d = new Date(Number(y), Number(m) - 1, 1)
  return d.toLocaleDateString('en-MY', { month: 'long', year: 'numeric' })
}
// Null renders "—", not RM 0.00.
function fmtMyr(amount: number | null) {
  return amount == null ? '—' : formatMyr(amount)
}
function roleLabel(role: string) {
  return role.charAt(0).toUpperCase() + role.slice(1)
}
</script>

<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">
    <NuxtLink to="/admin/payroll" class="inline-flex items-center gap-1.5 text-[13px] mb-6 max-md:mb-5 transition-colors hover:opacity-80 active:opacity-60" style="color: var(--color-text-secondary);">
      <UIcon name="i-lucide-arrow-left" class="size-4" /> All payroll
    </NuxtLink>

    <div v-if="loading" class="text-center py-16" style="color: var(--color-text-secondary);">Loading payroll…</div>

    <div v-else-if="error || !detail" class="rounded-2xl border p-12 text-center" :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }">
      <UIcon name="i-lucide-banknote" class="size-8 mb-3 mx-auto" :style="{ color: 'var(--color-text-tertiary)' }" />
      <p class="text-[14px] font-medium" :style="{ color: 'var(--color-text)' }">{{ error || 'Not found' }}</p>
    </div>

    <template v-else>
      <!-- Header -->
      <div class="flex items-start justify-between gap-4 flex-wrap mb-6 md:mb-8">
        <div class="flex items-center gap-3 max-md:min-w-0">
          <span class="size-12 rounded-2xl inline-flex items-center justify-center text-[18px] font-bold shrink-0" :style="{ background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }">
            {{ detail.user.name.charAt(0).toUpperCase() }}
          </span>
          <div class="max-md:min-w-0">
            <h1 class="text-[24px] font-bold tracking-tight max-md:wrap-break-word" style="color: var(--color-text);">{{ detail.user.name }}</h1>
            <p v-if="detail.user.collaborator" class="text-[13px] mt-0.5" style="color: var(--color-text-secondary);">
              Collaborator · paid on agreed terms
            </p>
            <p v-else class="text-[13px] mt-0.5" style="color: var(--color-text-secondary);">
              {{ roleLabel(detail.user.role) }} · Allowance {{ fmtMyr(detail.user.monthly_allowance_myr) }}
            </p>
            <p v-if="detail.user.collaborator && detail.user.agreed_terms" class="text-[12px] mt-1 whitespace-pre-line break-words max-w-xl" style="color: var(--color-text-tertiary);">{{ detail.user.agreed_terms }}</p>
          </div>
        </div>
        <div class="flex items-center gap-2 max-md:w-full">
          <NuxtLink :to="`/admin/users/${detail.user.id}`" class="btn-pill btn-pill-ghost text-[13px] max-md:flex-1">
            <UIcon name="i-lucide-user" class="size-4" /> Profile
          </NuxtLink>
          <label v-if="detail.years.length" class="block">
            <AdminSelect v-model="selectedYear" :items="yearItems" class="w-28" />
          </label>
        </div>
      </div>

      <!-- No history -->
      <div v-if="!detail.years.length" class="rounded-2xl border p-12 text-center" :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }">
        <UIcon name="i-lucide-receipt" class="size-8 mb-3 mx-auto" :style="{ color: 'var(--color-text-tertiary)' }" />
        <p class="text-[14px] font-medium mb-1" :style="{ color: 'var(--color-text)' }">No payslips yet</p>
        <p class="text-[12px]" :style="{ color: 'var(--color-text-secondary)' }">
          {{ detail.user.collaborator
            ? `Record ${detail.user.name.split(' ')[0]}'s first payment from the Collaborators section on the payroll roster.`
            : `Generate ${detail.user.name.split(' ')[0]}'s first payslip from the payroll roster.` }}
        </p>
      </div>

      <template v-else>
        <!-- Yearly tiles -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-8 max-md:mb-6">
          <div v-for="t in tiles" :key="t.key" class="rounded-2xl border p-4" :style="{ background: 'var(--color-bg-elevated)', borderColor: 'var(--color-border)' }">
            <span class="size-9 rounded-xl inline-flex items-center justify-center mb-3" :style="{ background: t.bg, color: t.fg }">
              <UIcon name="i-lucide-banknote" class="size-[18px]" />
            </span>
            <p class="text-[22px] sm:text-[24px] max-sm:text-[19px] font-bold tracking-tight tabular-nums" style="color: var(--color-text);">{{ t.value }}</p>
            <p class="text-[12px] mt-0.5" style="color: var(--color-text-secondary);">{{ t.label }} · {{ selectedYear }}</p>
          </div>
        </div>

        <!-- Month-by-month -->
        <h2 class="text-[13px] font-semibold uppercase tracking-widest mb-3" style="color: var(--color-text-tertiary);">{{ selectedYear }} payslips</h2>
        <div v-if="!entriesForYear.length" class="rounded-2xl border px-6 py-10 text-center" :style="{ background: 'var(--color-bg-elevated)', borderColor: 'var(--color-border)' }">
          <p class="text-[13px]" style="color: var(--color-text-secondary);">No payslips in {{ selectedYear }}.</p>
        </div>
        <div v-else class="rounded-2xl border divide-y" :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-elevated)' }">
          <div v-for="e in entriesForYear" :key="e.id" class="flex items-center justify-between gap-3 px-4 py-3.5 max-md:flex-col max-md:items-stretch max-md:gap-2.5">
            <div class="min-w-0">
              <p class="text-[13px] font-semibold flex items-center gap-1.5 max-md:flex-wrap" style="color: var(--color-text);">
                {{ entryLabel(e) }}
                <span v-if="e.kind === 'one_time'" class="text-[10px] font-semibold uppercase tracking-wide px-1.5 py-0.5 rounded" :style="{ color: 'var(--color-accent)', background: 'var(--color-accent-soft)' }">One-time</span>
              </p>
              <!-- One-time: bonus + optional swept extras. Monthly: allowance + extras. Legacy: none. -->
              <p v-if="e.kind === 'one_time'" class="text-[11px] tabular-nums truncate max-w-md" style="color: var(--color-text-tertiary);">
                {{ oneTimeBreakdown(e) }} · {{ fmtMonth(e.period_label) }}
              </p>
              <p v-else-if="!e.legacy" class="text-[11px] tabular-nums" style="color: var(--color-text-tertiary);">
                Allowance {{ fmtMyr(e.allowance_snapshot_myr) }} · Extras {{ fmtMyr(e.task_extras_myr) }}<span v-if="e.tasks.length"> ({{ e.tasks.length }})</span>
              </p>
              <p v-if="e.note" class="text-[11px] truncate max-w-80" style="color: var(--color-text-tertiary);">{{ e.note }}</p>
            </div>
            <div class="flex items-center gap-3 shrink-0 max-md:gap-2 max-md:flex-wrap">
              <span class="text-[14px] font-semibold tabular-nums max-md:mr-auto" style="color: var(--color-text);">{{ fmtMyr(e.gross_myr) }}</span>
              <span
                class="inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full text-[11px] font-medium whitespace-nowrap"
                :style="e.settled
                  ? { background: 'var(--status-succeeded-bg)', color: 'var(--color-success)' }
                  : { background: 'var(--status-refunded-bg)', color: 'var(--color-warning)' }">
                <span class="size-1.5 rounded-full" :style="{ background: e.settled ? 'var(--color-success)' : 'var(--color-warning)' }" aria-hidden="true" />
                {{ e.settled ? `Paid ${fmtDate(e.paid_at)}` : 'Pending' }}
              </span>
              <button v-if="!e.settled" type="button" class="btn-table-action is-accent max-md:h-9! max-md:px-3.5!" @click="openSettle(e)">
                <UIcon name="i-lucide-check" class="size-3.5" />Settle
              </button>
            </div>
          </div>
        </div>
      </template>
    </template>

    <!-- Settle confirmation -->
    <Teleport to="body">
      <Transition name="confirm-fade">
        <div v-if="pendingSettle" class="confirm-overlay" @click.self="pendingSettle = null">
          <div class="confirm-card" :style="{ background: 'var(--color-bg)', borderColor: 'var(--color-border)', boxShadow: 'var(--shadow-lg)' }">
            <h2 class="text-[17px] font-bold tracking-tight mb-2" style="color: var(--color-text);">Settle {{ entryLabel(pendingSettle) }}?</h2>
            <p class="text-[13px] leading-relaxed mb-4" style="color: var(--color-text-secondary);">
              Records {{ fmtMyr(pendingSettle.gross_myr) }} paid to {{ detail?.user.name ?? 'this teammate' }}
              <template v-if="pendingSettle.tasks.length"> and marks {{ pendingSettle.tasks.length }} linked task {{ pendingSettle.tasks.length === 1 ? 'extra' : 'extras' }} paid</template>.
              This can't be undone here.
            </p>
            <div class="mb-6">
              <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Method</span>
              <div class="flex flex-wrap gap-1.5 mt-1.5">
                <button v-for="m in methodOptions" :key="m.value" type="button" class="standard-pill" :style="settleMethod === m.value ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : {}" @click="settleMethod = m.value">{{ m.label }}</button>
              </div>
            </div>
            <div class="flex items-center justify-end gap-2">
              <button type="button" class="btn-pill btn-pill-ghost text-[13px]" :disabled="settling" @click="pendingSettle = null">Cancel</button>
              <button type="button" class="btn-pill btn-pill-accent text-[13px]" :disabled="settling" @click="confirmSettle">
                {{ settling ? 'Settling…' : 'Settle payslip' }}
              </button>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<style scoped>
.confirm-overlay {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px;
  background: rgba(0, 0, 0, 0.4);
  backdrop-filter: blur(3px);
}
.confirm-card {
  width: 100%;
  max-width: 440px;
  border-radius: 20px;
  border-width: 1px;
  padding: 24px;
}
.confirm-fade-enter-active,
.confirm-fade-leave-active {
  transition: opacity 0.2s ease;
}
.confirm-fade-enter-from,
.confirm-fade-leave-to {
  opacity: 0;
}
/* Mobile only (<768px) — desktop untouched. */
@media (max-width: 767.98px) {
  .confirm-overlay { padding: 16px; }
  .confirm-card { padding: 20px; }
  .standard-pill { padding: 0.5rem 0.875rem; font-size: 13px; }
}
@media (prefers-reduced-motion: reduce) {
  .confirm-fade-enter-active,
  .confirm-fade-leave-active { transition: none; }
}
</style>
