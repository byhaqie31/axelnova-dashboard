<script setup lang="ts">
// "What's next" — everything waiting on the founder, most urgent first
// (GET /api/v1/admin/dashboard/next): overdue money, late deliveries, quotes
// about to lapse, unanswered inquiries, feedback to approve … Four cards a
// page with ‹ › to page through, pills to narrow by group, and each card a
// link straight to the record to act on.
import { formatMyr } from '~/utils/money'
import { nextIcon, pageCount, pageOf, type NextGroup, type NextItem, type NextResponse, type NextTone } from '~/utils/dashboard'

const PAGE_SIZE = 4

const { apiFetch } = useAdminAuth()

const data = ref<NextResponse | null>(null)
const loading = ref(true)
const error = ref('')
const group = ref<'all' | NextGroup>('all')
const page = ref(1)

async function load() {
  loading.value = true
  error.value = ''
  try {
    data.value = await apiFetch<NextResponse>('/api/v1/admin/dashboard/next')
  }
  catch {
    error.value = 'Couldn’t load what’s next.'
  }
  finally {
    loading.value = false
  }
}
onMounted(load)

const groups = computed(() => [
  { value: 'all' as const, label: 'All' },
  { value: 'money' as const, label: 'Money' },
  { value: 'sales' as const, label: 'Sales' },
  { value: 'other' as const, label: 'Other' },
].map(g => ({ ...g, count: data.value?.counts[g.value] ?? 0 })))

const filtered = computed<NextItem[]>(() => {
  const items = data.value?.items ?? []
  return group.value === 'all' ? items : items.filter(i => i.group === group.value)
})
const pages = computed(() => pageCount(filtered.value.length, PAGE_SIZE))
const visible = computed(() => pageOf(filtered.value, page.value, PAGE_SIZE))
watch(group, () => { page.value = 1 })

// Status colours carry the urgency, always beside an icon and the kind label.
const TONE: Record<NextTone, { fg: string, bg: string }> = {
  danger: { fg: 'var(--color-danger)', bg: 'var(--color-danger-soft)' },
  warning: { fg: 'var(--color-warning)', bg: 'var(--color-warning-soft)' },
  info: { fg: 'var(--color-accent)', bg: 'var(--color-accent-soft)' },
}
</script>

<template>
  <section class="dash-card p-5 md:p-6" aria-labelledby="next-title">
    <div class="flex items-start justify-between gap-3 mb-4">
      <div class="min-w-0">
        <h2 id="next-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">What’s next</h2>
        <p class="text-[12px] mt-0.5" style="color: var(--color-text-secondary);">
          <template v-if="loading">Checking…</template>
          <template v-else-if="data?.counts.all">{{ data.counts.all }} {{ data.counts.all === 1 ? 'thing needs' : 'things need' }} you, most urgent first</template>
          <template v-else>You’re all caught up</template>
        </p>
      </div>
      <div class="flex items-center gap-0.5 shrink-0">
        <button type="button" class="dash-icon-btn" aria-label="Refresh" :disabled="loading" @click="load">
          <UIcon name="i-lucide-refresh-cw" class="size-4" :class="{ 'animate-spin': loading }" />
        </button>
        <template v-if="pages > 1">
          <button type="button" class="dash-icon-btn" aria-label="Previous" :disabled="page <= 1" @click="page--">
            <UIcon name="i-lucide-chevron-left" class="size-4" />
          </button>
          <span class="text-[12px] tabular-nums px-1" style="color: var(--color-text-secondary);">{{ page }} / {{ pages }}</span>
          <button type="button" class="dash-icon-btn" aria-label="Next" :disabled="page >= pages" @click="page++">
            <UIcon name="i-lucide-chevron-right" class="size-4" />
          </button>
        </template>
      </div>
    </div>

    <div v-if="data?.counts.all" class="flex flex-wrap gap-1.5 mb-4" role="group" aria-label="Show">
      <button
        v-for="g in groups" :key="g.value"
        type="button"
        class="standard-pill max-md:py-2! max-md:px-3.5!"
        :aria-pressed="group === g.value"
        :disabled="g.value !== 'all' && !g.count"
        :style="group === g.value ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : {}"
        @click="group = g.value">
        {{ g.label }}
        <span class="tabular-nums opacity-70">{{ g.count }}</span>
      </button>
    </div>

    <p v-if="error" class="text-[13px]" style="color: var(--color-danger);">{{ error }}</p>

    <div v-else-if="loading && !data" class="grid sm:grid-cols-2 gap-3">
      <div v-for="n in 4" :key="n" class="next-card next-skeleton" />
    </div>

    <div
      v-else-if="!filtered.length"
      class="rounded-xl border border-dashed p-8 text-center"
      :style="{ borderColor: 'var(--color-border-strong)' }">
      <UIcon name="i-lucide-circle-check" class="size-7 mx-auto mb-2" style="color: var(--color-success);" />
      <p class="text-[13px] font-medium" style="color: var(--color-text);">Nothing waiting on you</p>
      <p class="text-[12px] mt-0.5" style="color: var(--color-text-secondary);">New inquiries, due invoices and quotes about to lapse show up here.</p>
    </div>

    <ul v-else class="grid sm:grid-cols-2 gap-3">
      <li v-for="item in visible" :key="item.key" class="min-w-0">
        <NuxtLink :to="item.url" class="next-card group">
          <div class="flex items-center gap-2 mb-2.5">
            <span class="size-7 rounded-lg inline-flex items-center justify-center shrink-0" :style="{ background: TONE[item.tone].bg, color: TONE[item.tone].fg }">
              <UIcon :name="nextIcon(item.kind)" class="size-4" />
            </span>
            <span class="text-[12px] font-medium truncate" :style="{ color: TONE[item.tone].fg }">{{ item.kind }}</span>
            <UIcon name="i-lucide-arrow-up-right" class="next-go size-4 ml-auto shrink-0" style="color: var(--color-text-tertiary);" />
          </div>
          <p class="text-[14px] font-semibold leading-snug truncate" style="color: var(--color-text);">{{ item.title }}</p>
          <p class="text-[12px] mt-0.5 line-clamp-2" style="color: var(--color-text-secondary);">{{ item.detail }}</p>
          <p v-if="item.amount_myr !== null" class="text-[15px] font-bold tabular-nums mt-2" style="color: var(--color-text);">{{ formatMyr(item.amount_myr) }}</p>
        </NuxtLink>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.next-card {
  display: block;
  height: 100%;
  min-height: 124px;
  padding: 14px;
  border: 1px solid var(--color-border);
  border-radius: 14px;
  background: var(--color-bg);
  transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
}
.next-card:hover,
.next-card:focus-visible {
  border-color: var(--color-border-strong);
  box-shadow: var(--shadow-sm);
  transform: translateY(-1px);
}
.next-go {
  opacity: 0;
  transition: opacity 0.15s ease;
}
.next-card:hover .next-go,
.next-card:focus-visible .next-go {
  opacity: 1;
}
.next-skeleton {
  background: var(--color-bg-secondary);
  border-color: transparent;
  animation: next-pulse 1.4s ease-in-out infinite;
}
@keyframes next-pulse {
  50% { opacity: 0.55; }
}
.dash-icon-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  border-radius: 9999px;
  color: var(--color-text-secondary);
  transition: background 0.15s ease, color 0.15s ease;
}
.dash-icon-btn:hover:not(:disabled) {
  background: var(--color-bg-secondary);
  color: var(--color-text);
}
.dash-icon-btn:disabled {
  color: var(--color-text-tertiary);
  opacity: 0.5;
}
@media (max-width: 767.98px) {
  .dash-icon-btn { width: 40px; height: 40px; }
}
@media (prefers-reduced-motion: reduce) {
  .next-card, .next-go { transition: none; }
  .next-card:hover { transform: none; }
  .next-skeleton { animation: none; }
}
</style>
