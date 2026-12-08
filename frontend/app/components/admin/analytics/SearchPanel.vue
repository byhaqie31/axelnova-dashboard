<script setup lang="ts">
// The Google Search part of the analytics page — our nightly copy of Search
// Console (GET /api/v1/admin/analytics/search). Tabs for what people searched,
// which pages Google showed, countries and devices, and Discover (Google's
// phone feed — pages only; it has no searches). 25 rows a page. When Search
// Console isn't connected yet, it says so and lists the setup steps.
import { formatEmailTime } from '~/utils/emailStatus'
import { pageLabel } from '~/utils/pageLabel'
import { shortDay, type SearchPage, type SearchStatus } from '~/utils/analyticsReport'

const props = defineProps<{
  month: string
  status: SearchStatus | null
}>()

const { apiFetch } = useAdminAuth()

type Tab = 'query' | 'page' | 'country' | 'device' | 'discover'
const TABS: { value: Tab, label: string }[] = [
  { value: 'query', label: 'Searches' },
  { value: 'page', label: 'Pages' },
  { value: 'country', label: 'Countries' },
  { value: 'device', label: 'Devices' },
  { value: 'discover', label: 'Discover' },
]
const COLUMN: Record<Tab, string> = {
  query: 'What people searched',
  page: 'Page',
  country: 'Country',
  device: 'Device',
  discover: 'Page in Discover',
}

const tab = ref<Tab>('query')
const page = ref(1)
const data = ref<SearchPage | null>(null)
const loading = ref(false)
const error = ref('')

async function load() {
  if (!props.status?.configured && !props.status?.latest_date) return
  loading.value = true
  error.value = ''
  try {
    const query = tab.value === 'discover'
      ? { month: props.month, type: 'discover', dimension: 'page', page: String(page.value) }
      : { month: props.month, type: 'web', dimension: tab.value, page: String(page.value) }
    data.value = await apiFetch<SearchPage>('/api/v1/admin/analytics/search', { query })
  }
  catch {
    error.value = 'Couldn’t load the Google numbers.'
  }
  finally {
    loading.value = false
  }
}

watch(() => [props.month, props.status?.configured], () => { page.value = 1; load() }, { immediate: true })
watch(tab, () => { page.value = 1; load() })
watch(page, load)

function label(key: string, text: string): string {
  if (tab.value === 'page' || tab.value === 'discover') {
    try {
      return pageLabel(new URL(key).pathname)
    }
    catch {
      return text
    }
  }
  if (tab.value === 'device') return text.charAt(0) + text.slice(1).toLowerCase()
  return text
}
function sub(key: string): string | null {
  if (tab.value !== 'page' && tab.value !== 'discover') return null
  try {
    return new URL(key).pathname
  }
  catch {
    return null
  }
}

const connected = computed(() => !!props.status?.configured)
</script>

<template>
  <section class="dash-card p-5 md:p-6" aria-labelledby="google-title">
    <div class="flex items-start justify-between gap-3 flex-wrap mb-4">
      <div>
        <h2 id="google-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Google Search</h2>
        <p class="text-[12px] mt-0.5" style="color: var(--color-text-secondary);">
          From Google Search Console. Google’s numbers run 2–3 days behind<template v-if="status?.latest_date">, data to {{ shortDay(status.latest_date) }}</template><template v-if="status?.last_synced_at"> · last copied {{ formatEmailTime(status.last_synced_at) }}</template>.
        </p>
      </div>
    </div>

    <p
      v-if="status?.last_error" class="flex items-start gap-1.5 text-[12px] mb-4 rounded-xl px-3 py-2"
      :style="{ background: 'var(--color-danger-soft)', color: 'var(--color-danger)' }">
      <UIcon name="i-lucide-triangle-alert" class="size-3.5 shrink-0 mt-0.5" />
      <span>The last copy from Google failed ({{ formatEmailTime(status.last_error.at) }}): {{ status.last_error.message }}</span>
    </p>

    <!-- Not connected yet: what to do. -->
    <div
      v-if="!connected && !status?.latest_date"
      class="rounded-xl border border-dashed p-5"
      :style="{ borderColor: 'var(--color-border-strong)' }">
      <p class="flex items-center gap-2 text-[14px] font-medium mb-2" style="color: var(--color-text);">
        <UIcon name="i-lucide-plug" class="size-4" style="color: var(--color-text-tertiary);" />
        Search Console isn’t connected yet
      </p>
      <ol class="list-decimal pl-5 space-y-1 text-[12px]" style="color: var(--color-text-secondary);">
        <li>In Google Cloud, create a project, turn on the <b>Google Search Console API</b> and create a <b>service account</b> with a JSON key.</li>
        <li>In Search Console › Settings › Users and permissions, add the service account’s email with <b>Restricted</b> access.</li>
        <li>On the server, set <code>GOOGLE_SEARCH_CONSOLE_PROPERTY</code> (e.g. <code>sc-domain:axelnovaventures.com</code>) and <code>GOOGLE_SEARCH_CONSOLE_CREDENTIALS</code> (the key, base64).</li>
        <li>Run <code>php artisan search-console:sync --from=</code> with a date 16 months back, once. After that it copies every night at 6am.</li>
      </ol>
      <p class="text-[11px] mt-2" style="color: var(--color-text-tertiary);">Full steps: docs/global/ANALYTICS.md</p>
    </div>

    <template v-else>
      <div class="flex flex-wrap gap-1.5 mb-4" role="tablist" aria-label="Google breakdown">
        <button
          v-for="t in TABS" :key="t.value"
          type="button" role="tab" :aria-selected="tab === t.value"
          class="standard-pill max-md:py-2! max-md:px-3.5!"
          :style="tab === t.value ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : {}"
          @click="tab = t.value">{{ t.label }}</button>
      </div>

      <p v-if="error" class="text-[13px]" style="color: var(--color-danger);">{{ error }}</p>
      <p v-else-if="!data && loading" class="text-[13px] py-6 text-center" style="color: var(--color-text-tertiary);">Loading…</p>
      <p v-else-if="data && !data.rows.length" class="text-[13px] py-6 text-center" style="color: var(--color-text-secondary);">
        No Google data for this month<template v-if="tab === 'discover'"> in Discover — it appears once Google shows a page in the feed</template>.
      </p>

      <div v-else-if="data" class="overflow-x-auto -mx-1" :class="{ 'opacity-50': loading }">
        <table class="w-full text-left text-[13px]">
          <thead>
            <tr>
              <th class="px-1 pb-2 text-[11px] font-semibold uppercase tracking-wider" style="color: var(--color-text-tertiary);">{{ COLUMN[tab] }}</th>
              <th v-for="h in ['Clicks', 'Impressions', 'CTR']" :key="h" class="px-1 pb-2 text-right text-[11px] font-semibold uppercase tracking-wider" style="color: var(--color-text-tertiary);">{{ h }}</th>
              <th v-if="tab !== 'discover'" class="px-1 pb-2 text-right text-[11px] font-semibold uppercase tracking-wider" style="color: var(--color-text-tertiary);" title="Average position in Google's results — lower is better">Position</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in data.rows" :key="row.key" class="border-t" :style="{ borderColor: 'var(--color-border)' }">
              <td class="px-1 py-2 max-w-[340px]">
                <span class="block truncate" style="color: var(--color-text);" :title="row.key">{{ label(row.key, row.label) }}</span>
                <span v-if="sub(row.key)" class="block text-[11px] truncate" style="color: var(--color-text-tertiary);">{{ sub(row.key) }}</span>
              </td>
              <td class="px-1 py-2 text-right tabular-nums font-semibold" style="color: var(--color-text);">{{ row.clicks.toLocaleString() }}</td>
              <td class="px-1 py-2 text-right tabular-nums" style="color: var(--color-text-secondary);">{{ row.impressions.toLocaleString() }}</td>
              <td class="px-1 py-2 text-right tabular-nums" style="color: var(--color-text-secondary);">{{ row.ctr }}%</td>
              <td v-if="tab !== 'discover'" class="px-1 py-2 text-right tabular-nums" style="color: var(--color-text-secondary);">{{ row.position ?? '—' }}</td>
            </tr>
          </tbody>
        </table>

        <div v-if="data.last_page > 1" class="flex items-center justify-end gap-1 mt-3">
          <span class="text-[12px] tabular-nums mr-2" style="color: var(--color-text-secondary);">{{ data.total.toLocaleString() }} in all</span>
          <button type="button" class="sp-btn" :disabled="page <= 1" @click="page--">
            <UIcon name="i-lucide-arrow-left" class="size-4" />Prev
          </button>
          <span class="text-[12px] tabular-nums px-1" style="color: var(--color-text-secondary);">{{ page }} / {{ data.last_page }}</span>
          <button type="button" class="sp-btn" :disabled="page >= data.last_page" @click="page++">
            Next<UIcon name="i-lucide-arrow-right" class="size-4" />
          </button>
        </div>
      </div>
    </template>
  </section>
</template>

<style scoped>
code {
  font-size: 11px;
  padding: 1px 4px;
  border-radius: 4px;
  background: var(--color-bg-secondary);
  color: var(--color-text);
}
/* Borderless, like AdminPagination's Prev / Next. */
.sp-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  height: 32px;
  padding: 0 0.625rem;
  border-radius: 9999px;
  font-size: 12px;
  font-weight: 500;
  color: var(--color-text);
  transition: background 0.15s ease;
}
.sp-btn:hover:not(:disabled) {
  background: var(--color-bg-secondary);
}
.sp-btn:disabled {
  color: var(--color-text-tertiary);
}
@media (max-width: 767.98px) {
  .sp-btn { height: 40px; }
}
</style>
