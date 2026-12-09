<script setup lang="ts">
// Every email the dashboard has sent, from the first one. Reads our own
// email log (GET /api/v1/admin/emails with no record or address), which is
// never pruned: Resend keeps an email for only 30 days, so past that this is
// the only history. A row is the recipient, subject, status, route and the
// record it was about; "View email" opens the saved content (emails sent once
// content capture went live — AdminEmailPreview).
import {
  emailPillKey,
  emailRelatedLabel,
  emailRelatedLink,
  emailRouteLabel,
  formatEmailTime,
  isEmailProblem,
  triggeredByLabel,
  type EmailLogRow,
} from '~/utils/emailStatus'

definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

const { apiFetch } = useAdminAuth()

interface EmailsMeta {
  current_page: number
  last_page: number
  total: number
  problems: number
  routes: Partial<Record<'resend' | 'hostinger', number>>
  first_sent_at: string | null
}

const rows = ref<EmailLogRow[]>([])
const meta = ref<EmailsMeta | null>(null)
const loading = ref(true)
const error = ref('')
const previewing = ref<EmailLogRow | null>(null)

const route = useRoute()

const filters = reactive({
  search: '',
  // ?status=problems opens pre-filtered (the dashboard's "What's next" link).
  status: '',
  route: '',
  audience: '',
  page: 1,
})

const statusOptions = [
  { value: '', label: 'All' },
  { value: 'delivered', label: 'Delivered' },
  { value: 'sent', label: 'Sent' },
  { value: 'delayed', label: 'Delayed' },
  { value: 'problems', label: 'Needs attention' },
  { value: 'bounced', label: 'Bounced' },
  { value: 'complained', label: 'Spam complaint' },
  { value: 'failed', label: 'Failed' },
]

const routeOptions = [
  { value: '', label: 'All routes' },
  { value: 'resend', label: 'Resend' },
  { value: 'hostinger', label: 'Hostinger backup' },
]

const audienceOptions = [
  { value: '', label: 'Everyone' },
  { value: 'client', label: 'Clients' },
  { value: 'partner', label: 'Partners' },
  { value: 'team', label: 'Team' },
  { value: 'admin', label: 'You' },
]

if (typeof route.query.status === 'string' && statusOptions.some(o => o.value === route.query.status)) {
  filters.status = route.query.status
}

const activeFilterCount = computed(() => (filters.route ? 1 : 0) + (filters.audience ? 1 : 0))
function clearSecondary() {
  filters.route = ''
  filters.audience = ''
}
// Phone filter sheet: status sits in the sheet too, so its reset clears it.
function clearFilters() {
  clearSecondary()
  filters.status = ''
}

async function fetchEmails() {
  loading.value = true
  error.value = ''
  try {
    const query: Record<string, string> = { page: String(filters.page) }
    if (filters.search) query.search = filters.search
    if (filters.status) query.status = filters.status
    if (filters.route) query.route = filters.route
    if (filters.audience) query.audience = filters.audience

    const res = await apiFetch<{ data: EmailLogRow[], meta: EmailsMeta }>('/api/v1/admin/emails', { query })
    rows.value = res.data
    meta.value = res.meta
  }
  catch {
    error.value = 'Failed to load emails. Check your session.'
  }
  finally {
    loading.value = false
  }
}

onMounted(fetchEmails)

let searchTimer: ReturnType<typeof setTimeout>
watch(() => filters.search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { filters.page = 1; fetchEmails() }, 400)
})
watch(() => [filters.status, filters.route, filters.audience], () => {
  if (filters.page !== 1) filters.page = 1
  else fetchEmails()
})
watch(() => filters.page, fetchEmails)

const since = computed(() => {
  const iso = meta.value?.first_sent_at
  if (!iso) return null
  return new Date(iso).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Kuala_Lumpur' })
})

const resendCount = computed(() => meta.value?.routes?.resend ?? 0)
const hostingerCount = computed(() => meta.value?.routes?.hostinger ?? 0)
const problems = computed(() => meta.value?.problems ?? 0)

function sentLine(row: EmailLogRow): string {
  return [formatEmailTime(row.sent_at ?? row.created_at), triggeredByLabel(row.triggered_by)].join(' · ')
}
</script>

<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">
    <div class="mb-6 md:mb-8">
      <h1 class="text-[24px] md:text-[28px] font-bold tracking-tight" style="color: var(--color-text);">Emails</h1>
      <p class="text-[14px] mt-1 max-w-3xl" style="color: var(--color-text-secondary);">
        Every email the dashboard has sent<template v-if="since">, logged since {{ since }}</template>.
        Resend keeps an email for 30 days; this log keeps it for good — the recipient, subject, status and what it was about, plus the email itself for anything sent once content saving went live.
      </p>
    </div>

    <!-- Route split + a shortcut to the problems, for everything matching the search and filters. -->
    <div
      v-if="meta && (resendCount || hostingerCount || problems)"
      class="flex flex-wrap items-center gap-x-4 gap-y-1.5 mb-5 text-[12px]"
      style="color: var(--color-text-secondary);">
      <span class="inline-flex items-center gap-1.5">
        <UIcon name="i-lucide-send" class="size-3.5" style="color: var(--color-text-tertiary);" />
        Resend <span class="font-semibold tabular-nums" style="color: var(--color-text);">{{ resendCount }}</span>
      </span>
      <span class="inline-flex items-center gap-1.5">
        <UIcon name="i-lucide-life-buoy" class="size-3.5" style="color: var(--color-text-tertiary);" />
        Hostinger backup <span class="font-semibold tabular-nums" style="color: var(--color-text);">{{ hostingerCount }}</span>
      </span>
      <button
        v-if="problems && filters.status !== 'problems'"
        type="button"
        class="inline-flex items-center gap-1.5 font-medium transition-opacity hover:opacity-70 max-md:py-1.5"
        style="color: var(--color-danger);"
        @click="filters.status = 'problems'">
        <UIcon name="i-lucide-triangle-alert" class="size-3.5" />
        {{ problems }} {{ problems === 1 ? 'needs' : 'need' }} attention
      </button>
    </div>

    <div class="flex flex-wrap items-center gap-3 mb-6">
      <AdminExpandingSearch v-model="filters.search" placeholder="Search by recipient, name or subject…" />
      <AdminFilterMenu :active-count="activeFilterCount" class="max-md:hidden" @clear="clearSecondary">
        <AdminFilterPills v-model="filters.route" label="Route" :options="routeOptions" />
        <AdminFilterPills v-model="filters.audience" label="Sent to" :options="audienceOptions" />
      </AdminFilterMenu>
      <AdminStatusFilter v-model="filters.status" :options="statusOptions" :total="meta?.total ?? null" class="ml-auto max-md:hidden" />
      <AdminFilterSheet :active-count="activeFilterCount + (filters.status ? 1 : 0)" :total="meta?.total ?? null" @clear="clearFilters">
        <AdminFilterPills v-model="filters.status" label="Status" :options="statusOptions" />
        <AdminFilterPills v-model="filters.route" label="Route" :options="routeOptions" />
        <AdminFilterPills v-model="filters.audience" label="Sent to" :options="audienceOptions" />
      </AdminFilterSheet>
    </div>

    <p v-if="error" class="mb-6 text-[13px]" style="color: var(--color-danger);">{{ error }}</p>

    <div v-if="loading" class="text-center py-16" style="color: var(--color-text-secondary);">Loading emails…</div>

    <div
      v-else-if="!rows.length" class="rounded-2xl border p-12 text-center"
      :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }">
      <UIcon name="i-lucide-mail" class="size-8 mb-3 mx-auto" :style="{ color: 'var(--color-text-tertiary)' }" />
      <p class="text-[14px] font-medium mb-1" :style="{ color: 'var(--color-text)' }">No emails match</p>
      <p class="text-[12px]" :style="{ color: 'var(--color-text-secondary)' }">Try another search or clear the filters.</p>
    </div>

    <!-- Desktop: table -->
    <div v-else class="hidden md:block admin-table-card">
      <div class="overflow-x-auto">
        <table class="w-full text-left">
          <thead>
            <tr>
              <th
                v-for="h in ['Email', 'To', 'Status', 'Route', 'About', 'Sent', 'Action']" :key="h"
                class="px-4 py-3 text-[11px] font-semibold uppercase tracking-wider" style="color: var(--color-text-tertiary);">
                {{ h }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id" class="admin-table-row align-top" style="cursor: default;">
              <td class="px-4 py-3.5 max-w-[300px]">
                <p class="text-[13px] font-medium" :style="{ color: isEmailProblem(row.status) ? 'var(--color-danger)' : 'var(--color-text)' }">{{ row.type_label }}</p>
                <p v-if="row.subject" class="text-[11px] truncate" :title="row.subject" style="color: var(--color-text-tertiary);">{{ row.subject }}</p>
              </td>
              <td class="px-4 py-3.5 max-w-[240px]">
                <p v-if="row.to_name" class="text-[13px] truncate" style="color: var(--color-text);">{{ row.to_name }}</p>
                <p class="text-[11px] truncate" :title="row.to_email" style="color: var(--color-text-tertiary);">{{ row.to_email }}</p>
              </td>
              <td class="px-4 py-3.5 max-w-[220px]">
                <AdminStatusPill :status="emailPillKey(row.status)" />
                <p
                  v-if="row.status_detail" class="text-[11px] mt-1 break-words"
                  :style="{ color: isEmailProblem(row.status) ? 'var(--color-danger)' : 'var(--color-text-tertiary)' }">{{ row.status_detail }}</p>
              </td>
              <td class="px-4 py-3.5 text-[12px] whitespace-nowrap" style="color: var(--color-text-secondary);">
                {{ emailRouteLabel(row.route) ?? '—' }}
              </td>
              <td class="px-4 py-3.5 text-[12px] whitespace-nowrap">
                <NuxtLink
                  v-if="emailRelatedLink(row.related)" :to="emailRelatedLink(row.related)!"
                  class="font-medium hover:underline" style="color: var(--color-accent);">{{ emailRelatedLabel(row.related) }}</NuxtLink>
                <span v-else style="color: var(--color-text-secondary);">{{ emailRelatedLabel(row.related) ?? '—' }}</span>
              </td>
              <td class="px-4 py-3.5 text-[12px] whitespace-nowrap" style="color: var(--color-text-secondary);">
                {{ sentLine(row) }}
              </td>
              <!-- w-px: the column hugs its links, so they sit right after "Sent". -->
              <td class="px-4 py-3.5 w-px whitespace-nowrap">
                <div v-if="row.has_content || row.resend_url" class="flex flex-col items-start gap-1">
                  <button
                    v-if="row.has_content" type="button"
                    class="inline-flex items-center gap-1 text-[12px] font-medium whitespace-nowrap transition-opacity hover:opacity-70"
                    style="color: var(--color-accent);"
                    @click="previewing = row">
                    <UIcon name="i-lucide-mail-open" class="size-3.5" />
                    View email
                  </button>
                  <a
                    v-if="row.resend_url" :href="row.resend_url" target="_blank" rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 text-[12px] whitespace-nowrap" style="color: var(--color-text-secondary);">
                    View in Resend
                    <UIcon name="i-lucide-external-link" class="size-3.5" />
                  </a>
                </div>
                <span v-else class="text-[12px]" style="color: var(--color-text-tertiary);">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Mobile: cards -->
    <div v-if="!loading && rows.length" class="md:hidden space-y-2.5">
      <div
        v-for="row in rows" :key="row.id"
        class="rounded-xl border p-4"
        :style="{ borderColor: isEmailProblem(row.status) ? 'var(--color-danger)' : 'var(--color-border)', background: 'var(--color-bg)' }">
        <div class="flex items-start justify-between gap-3 mb-1">
          <p class="text-[13px] font-medium min-w-0" :style="{ color: isEmailProblem(row.status) ? 'var(--color-danger)' : 'var(--color-text)' }">{{ row.type_label }}</p>
          <AdminStatusPill :status="emailPillKey(row.status)" class="shrink-0" />
        </div>
        <p class="text-[12px] truncate" style="color: var(--color-text-secondary);">{{ row.to_name ? `${row.to_name} · ${row.to_email}` : row.to_email }}</p>
        <p v-if="row.subject" class="text-[11px] mt-0.5 truncate" style="color: var(--color-text-tertiary);">{{ row.subject }}</p>
        <p
          v-if="row.status_detail" class="text-[11px] mt-1 break-words"
          :style="{ color: isEmailProblem(row.status) ? 'var(--color-danger)' : 'var(--color-text-tertiary)' }">{{ row.status_detail }}</p>
        <div class="mt-3 pt-2 border-t flex items-center justify-between flex-wrap gap-x-3 gap-y-1 text-[11px]" :style="{ borderColor: 'var(--color-border)', color: 'var(--color-text-secondary)' }">
          <span>{{ sentLine(row) }}<template v-if="emailRouteLabel(row.route)"> · {{ emailRouteLabel(row.route) }}</template></span>
          <NuxtLink
            v-if="emailRelatedLink(row.related)" :to="emailRelatedLink(row.related)!"
            class="font-medium py-1" style="color: var(--color-accent);">{{ emailRelatedLabel(row.related) }}</NuxtLink>
          <span v-else-if="row.related">{{ emailRelatedLabel(row.related) }}</span>
        </div>
        <div v-if="row.has_content || row.resend_url" class="flex flex-wrap items-center gap-x-4 mt-1">
          <button
            v-if="row.has_content" type="button"
            class="inline-flex items-center gap-1 py-2 text-[12px] font-medium" style="color: var(--color-accent);"
            @click="previewing = row">
            <UIcon name="i-lucide-mail-open" class="size-3.5" />
            View email
          </button>
          <a
            v-if="row.resend_url" :href="row.resend_url" target="_blank" rel="noopener noreferrer"
            class="inline-flex items-center gap-1 py-2 text-[12px]" style="color: var(--color-text-secondary);">
            View in Resend
            <UIcon name="i-lucide-external-link" class="size-3.5" />
          </a>
        </div>
      </div>
    </div>

    <div v-if="meta && meta.last_page > 1" class="flex items-center justify-center gap-2 mt-6">
      <button :disabled="filters.page <= 1" class="btn-pill btn-pill-ghost text-[12px]" @click="filters.page--">← Prev</button>
      <span class="text-[13px]" style="color: var(--color-text-secondary);">{{ filters.page }} / {{ meta.last_page }}</span>
      <button :disabled="filters.page >= meta.last_page" class="btn-pill btn-pill-ghost text-[12px]" @click="filters.page++">Next →</button>
    </div>

    <AdminEmailPreview :row="previewing" @close="previewing = null" />
  </div>
</template>
