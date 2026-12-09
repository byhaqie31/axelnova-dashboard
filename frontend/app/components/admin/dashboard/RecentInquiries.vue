<script setup lang="ts">
// The dashboard's latest inquiries — Today / 7 days / 30 days, the newest six,
// each opening the inquiry. "What's next" carries the ones still waiting for a
// reply; this is the plain feed, whatever their status.
interface Inquiry {
  id: number
  name: string
  company: string | null
  project_type: string | null
  status: string
  created_at: string
}

const { apiFetch } = useAdminAuth()

const range = ref<'today' | '7d' | '30d'>('7d')
const rows = ref<Inquiry[]>([])
const loading = ref(true)

function dateFrom(): string {
  const d = new Date()
  if (range.value === '7d') d.setDate(d.getDate() - 7)
  else if (range.value === '30d') d.setDate(d.getDate() - 30)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

async function load() {
  loading.value = true
  try {
    const res = await apiFetch<{ data: Inquiry[] }>(`/api/v1/admin/inquiries?date_from=${dateFrom()}&page=1`)
    rows.value = res.data.slice(0, 6)
  }
  catch {
    rows.value = []
  }
  finally {
    loading.value = false
  }
}
onMounted(load)
watch(range, load)

function fmtDate(iso: string) {
  return new Date(iso).toLocaleDateString('en-MY', { day: 'numeric', month: 'short' })
}
</script>

<template>
  <section class="dash-card p-5 md:p-6 flex flex-col" aria-labelledby="inq-title">
    <div class="flex items-start justify-between gap-3 mb-3">
      <h2 id="inq-title" class="text-[17px] font-semibold tracking-tight" style="color: var(--color-text);">Recent inquiries</h2>
      <div class="inline-flex rounded-full border p-0.5 shrink-0" :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg)' }" role="group" aria-label="Range">
        <button
          v-for="r in [{ value: 'today', label: 'Today' }, { value: '7d', label: '7 days' }, { value: '30d', label: '30 days' }] as const" :key="r.value"
          type="button"
          class="px-2.5 py-1 max-md:py-1.5 rounded-full text-[12px] font-medium transition-colors"
          :aria-pressed="range === r.value"
          :style="range === r.value ? { background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : { color: 'var(--color-text-secondary)' }"
          @click="range = r.value">{{ r.label }}</button>
      </div>
    </div>

    <ul v-if="loading && !rows.length" class="-mx-2" aria-hidden="true">
      <li v-for="n in 4" :key="n" class="inq-row">
        <span class="flex-1 space-y-1.5">
          <span class="skeleton h-3.5 w-3/5" />
          <span class="skeleton h-3 w-2/5" />
        </span>
        <span class="skeleton h-5 w-16 rounded-full" />
      </li>
    </ul>
    <p v-else-if="!rows.length" class="text-[13px] py-6 text-center" style="color: var(--color-text-secondary);">No inquiries in this period.</p>

    <ul v-else class="-mx-2" :class="{ 'opacity-50': loading }">
      <li v-for="i in rows" :key="i.id">
        <NuxtLink :to="`/admin/inquiries/${i.id}`" class="inq-row">
          <span class="min-w-0">
            <span class="block text-[13px] font-medium truncate" style="color: var(--color-text);">{{ i.company ? `${i.name} · ${i.company}` : i.name }}</span>
            <span class="block text-[11px] truncate" style="color: var(--color-text-tertiary);">{{ i.project_type ?? 'General' }} · {{ fmtDate(i.created_at) }}</span>
          </span>
          <AdminStatusPill :status="i.status" class="shrink-0" />
        </NuxtLink>
      </li>
    </ul>

    <NuxtLink to="/admin/inquiries" class="inline-flex items-center gap-1 mt-auto pt-3 text-[12px] font-medium self-start transition-opacity hover:opacity-70 max-md:py-2" style="color: var(--color-accent);">
      All inquiries
      <UIcon name="i-lucide-arrow-right" class="size-3.5" />
    </NuxtLink>
  </section>
</template>

<style scoped>
.inq-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 8px;
  border-radius: 10px;
  transition: background 0.15s ease;
}
.inq-row:hover,
.inq-row:focus-visible {
  background: var(--color-bg-secondary);
}
@media (max-width: 767.98px) {
  .inq-row { min-height: 52px; }
}
</style>
