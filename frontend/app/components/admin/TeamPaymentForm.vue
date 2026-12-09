<script setup lang="ts">
// A one-off payment to a teammate or collaborator — a bonus or ad-hoc payout
// outside the monthly run (POST /v1/admin/payroll/one-time; founder-only).
// Collaborators are paid ONLY this way, on their agreed terms — which show
// above the amount when one is picked. Shared by Payroll's "Record one-time
// payment" dialog and the Record payment page's Team or collaborator choice:
// the host loads the roster (GET /v1/admin/payroll/roster) and supplies the
// card around it. `initialUserId` preselects someone (Payroll's per-collaborator
// Record payment); `cancellable` adds a Cancel button beside submit.
import { formatMyr } from '~/utils/money'

export interface TeamRosterRow {
  user_id: number
  name: string
  deactivated: boolean
  pending_extras_count: number
  pending_extras_myr: number
  collaborator?: boolean
  agreed_terms?: string | null
}

const props = defineProps<{ roster: TeamRosterRow[], cancellable?: boolean, initialUserId?: number }>()
const emit = defineEmits<{ recorded: [], cancel: [] }>()

const { apiFetch } = useAdminAuth()
const toast = useAdminToast()

// `collaboration` (Project collaboration — a one-off project with an engineer
// who has a team login) is also what a task's Mark paid records under, so it
// leads the list and is the default.
const types = [
  { value: 'collaboration', label: 'Project collaboration' },
  { value: 'signing', label: 'Signing' },
  { value: 'festive', label: 'Festive' },
  { value: 'performance', label: 'Performance' },
  { value: 'spot', label: 'Spot' },
  { value: 'other', label: 'Other' },
]
const methodOptions = [
  { value: 'bank_transfer', label: 'Bank transfer' },
  { value: 'duitnow', label: 'DuitNow' },
  { value: 'cash', label: 'Cash' },
  { value: 'other', label: 'Other' },
]

function todayIso() {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const firstActive = () => props.roster.find(r => !r.deactivated)?.user_id ?? props.roster[0]?.user_id ?? 0
const userId = ref(props.initialUserId && props.roster.some(r => r.user_id === props.initialUserId) ? props.initialUserId : firstActive())
const type = ref('collaboration')
const amount = ref('')
const includeTasks = ref(false)
const note = ref('')
const markPaid = ref(true)
const paidAt = ref(todayIso())
const method = ref('bank_transfer')
const saving = ref(false)

// The roster can land after mount (the Record payment page loads it lazily).
watch(() => props.roster, () => { if (!userId.value) userId.value = firstActive() })

// Teammates first, then collaborators — each labelled, so the two never blur.
const userItems = computed(() => [...props.roster.filter(r => !r.collaborator), ...props.roster.filter(r => r.collaborator)]
  .map(r => ({
    label: `${r.name}${r.collaborator ? ' · Collaborator' : ''}${r.deactivated ? ' (deactivated)' : ''}`,
    value: r.user_id,
  })))
const selected = computed(() => props.roster.find(r => r.user_id === userId.value) ?? null)
const amountNum = computed(() => {
  const n = Math.round(Number(amount.value))
  return Number.isFinite(n) && n > 0 ? n : 0
})
const pendingMyr = computed(() => selected.value?.pending_extras_myr ?? 0)
const pendingCount = computed(() => selected.value?.pending_extras_count ?? 0)
const canSubmit = computed(() =>
  userId.value > 0 && (amountNum.value > 0 || (includeTasks.value && pendingMyr.value > 0)))
const projected = computed(() => amountNum.value + (includeTasks.value ? pendingMyr.value : 0))

// Reset the task-include toggle when switching to someone with no pending extras;
// a collaborator's payout is project work, so the type follows to Project collaboration.
watch(userId, () => {
  if (pendingCount.value === 0) includeTasks.value = false
  if (selected.value?.collaborator) type.value = 'collaboration'
})

async function submit() {
  if (!canSubmit.value || saving.value) return
  const name = selected.value?.name ?? 'teammate'
  saving.value = true
  try {
    const body: Record<string, unknown> = {
      user_id: userId.value,
      one_time_type: type.value,
      discretionary_myr: amountNum.value,
      include_pending_tasks: includeTasks.value,
      mark_paid: markPaid.value,
    }
    if (markPaid.value) {
      body.paid_at = paidAt.value
      body.method = method.value
    }
    if (note.value.trim()) body.note = note.value.trim()
    await apiFetch('/api/v1/admin/payroll/one-time', { method: 'POST', body })
    toast.success('One-time payment recorded', `${formatMyr(projected.value)} for ${name}.`)
    emit('recorded')
  }
  catch (e) {
    const message = (e as { data?: { message?: string } } | null)?.data?.message
    toast.error('Couldn’t record the payment', message ?? 'Please try again.')
  }
  finally {
    saving.value = false
  }
}
</script>

<template>
  <!-- A container, so the fields pair up when the host is wide (the page), and stack in the dialog. -->
  <div class="@container">
    <div class="grid @lg:grid-cols-2 gap-x-3 gap-y-4 mb-4">
      <label class="block">
        <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Teammate or collaborator</span>
        <AdminSelect v-model="userId" :items="userItems" class="mt-1 w-full" />
      </label>
      <label class="block">
        <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Amount (RM)</span>
        <input v-model="amount" type="number" inputmode="numeric" min="0" step="1" placeholder="0" class="contact-input mt-1 w-full">
      </label>
    </div>

    <!-- A collaborator's agreed terms, right where the amount is decided. -->
    <div
      v-if="selected?.collaborator" class="rounded-xl border px-4 py-3 mb-4 flex items-start gap-2.5"
      :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }">
      <UIcon name="i-lucide-handshake" class="size-4 shrink-0 mt-0.5" style="color: var(--color-success);" />
      <div class="min-w-0">
        <p class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Agreed terms</p>
        <p v-if="selected.agreed_terms" class="text-[13px] mt-0.5 whitespace-pre-line break-words" style="color: var(--color-text);">{{ selected.agreed_terms }}</p>
        <p v-else class="text-[12px] mt-0.5" style="color: var(--color-text-secondary);">
          None on file — add them on <NuxtLink :to="`/admin/users/${selected.user_id}`" class="underline" :style="{ color: 'var(--color-accent)' }">their profile</NuxtLink>.
        </p>
      </div>
    </div>

    <div class="mb-4">
      <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Type</span>
      <div class="flex flex-wrap gap-1.5 mt-1.5">
        <button
          v-for="t in types" :key="t.value" type="button" class="standard-pill max-md:min-h-9"
          :style="type === t.value ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : {}"
          @click="type = t.value">{{ t.label }}</button>
      </div>
    </div>

    <!-- Optionally sweep pending task extras -->
    <label v-if="pendingCount > 0" class="flex items-start gap-2.5 mb-4 cursor-pointer select-none">
      <input v-model="includeTasks" type="checkbox" class="mt-0.5 size-4 shrink-0" style="accent-color: var(--color-accent);">
      <span class="text-[13px]" style="color: var(--color-text);">
        Also settle their {{ pendingCount }} pending task {{ pendingCount === 1 ? 'extra' : 'extras' }}
        <span class="font-semibold tabular-nums">({{ formatMyr(pendingMyr) }})</span> now
      </span>
    </label>

    <label class="block mb-4">
      <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Note (optional)</span>
      <input v-model="note" type="text" placeholder="e.g. Hari Raya 2026" class="contact-input mt-1 w-full">
    </label>

    <label class="flex items-center gap-2.5 mb-4 cursor-pointer select-none">
      <input v-model="markPaid" type="checkbox" class="size-4 shrink-0" style="accent-color: var(--color-accent);">
      <span class="text-[13px]" style="color: var(--color-text);">Mark as paid now</span>
    </label>

    <div v-if="markPaid" class="grid grid-cols-2 gap-3 mb-4">
      <label class="block">
        <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Paid date</span>
        <input v-model="paidAt" type="date" class="contact-input mt-1 w-full">
      </label>
      <label class="block">
        <span class="text-[11px] font-medium uppercase tracking-wider" style="color: var(--color-text-tertiary);">Method</span>
        <AdminSelect v-model="method" :items="methodOptions" class="mt-1 w-full" />
      </label>
    </div>

    <div class="rounded-xl border px-4 py-3 mb-5 flex items-center justify-between" :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-elevated)' }">
      <span class="text-[12px]" style="color: var(--color-text-secondary);">Total to record</span>
      <span class="text-[16px] font-bold tabular-nums" style="color: var(--color-accent);">{{ formatMyr(projected) }}</span>
    </div>

    <div v-if="cancellable" class="flex items-center justify-end gap-2 max-md:flex-col-reverse max-md:items-stretch">
      <button type="button" class="btn-pill btn-pill-ghost text-[13px]" :disabled="saving" @click="emit('cancel')">Cancel</button>
      <button type="button" class="btn-pill btn-pill-accent text-[13px]" :disabled="saving || !canSubmit" @click="submit">
        {{ saving ? 'Recording…' : markPaid ? 'Record payment' : 'Save as pending' }}
      </button>
    </div>
    <button
      v-else type="button" class="btn-pill btn-pill-primary w-full justify-center text-[13px]"
      :class="{ 'opacity-50': saving || !canSubmit }" :disabled="saving || !canSubmit" @click="submit">
      {{ saving ? 'Recording…' : markPaid ? 'Record payment' : 'Save as pending' }}
    </button>
  </div>
</template>
