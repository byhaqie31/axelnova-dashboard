<script setup lang="ts">
// "View email" — what an email said, as it left the dashboard. Feed:
// GET /api/v1/admin/emails/{id}/content (saved from the day content capture
// went live; one-time sign-in links are scrubbed before saving).
//
// The HTML is the email's own markup, so it renders ONLY in a sandboxed
// iframe: no scripts, an opaque origin (it can't reach the admin's session),
// and links open in a new tab. Opens over whatever is below it — the Emails
// page or a record's "View all" dialog — and Escape closes just this one.
import {
  emailPillKey,
  emailPreviewDoc,
  emailRelatedLink,
  formatEmailTime,
  formatFileSize,
  type EmailContent,
  type EmailLogRow,
} from '~/utils/emailStatus'

const props = defineProps<{
  /** The email to show; null = closed. */
  row: EmailLogRow | null
}>()
const emit = defineEmits<{ close: [] }>()

const { apiFetch } = useAdminAuth()

const content = ref<EmailContent | null>(null)
const loading = ref(false)
const error = ref('')
const view = ref<'email' | 'text'>('email')

async function load(id: number) {
  loading.value = true
  error.value = ''
  content.value = null
  try {
    const res = await apiFetch<{ data: EmailContent }>(`/api/v1/admin/emails/${id}/content`)
    // A slow answer for an email that's no longer open is dropped.
    if (props.row?.id !== id) return
    content.value = res.data
    view.value = res.data.html ? 'email' : 'text'
  }
  catch (e: unknown) {
    const msg = (e as { data?: { message?: string } })?.data?.message
    error.value = msg ?? 'Failed to load the email.'
  }
  finally {
    loading.value = false
  }
}

watch(() => props.row?.id, (id) => {
  if (id != null) load(id)
}, { immediate: true })

const srcdoc = computed(() => (content.value?.html ? emailPreviewDoc(content.value.html) : ''))
const relatedLink = computed(() => (props.row ? emailRelatedLink(props.row.related) : null))

// Capture phase + stopImmediatePropagation: Escape closes this dialog only,
// not a "View all" dialog it was opened from.
function onKeydown(e: KeyboardEvent) {
  if (e.key !== 'Escape') return
  e.stopImmediatePropagation()
  emit('close')
}
// Browser only: this component is server-rendered (closed) on every page that
// carries it, and there is no `window` on the server. It only ever opens on a
// click, so no immediate run is needed.
watch(() => props.row, (row) => {
  if (!import.meta.client) return
  if (row) window.addEventListener('keydown', onKeydown, true)
  else window.removeEventListener('keydown', onKeydown, true)
})
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown, true))
</script>

<template>
  <Teleport to="body">
    <Transition name="confirm-fade">
      <div v-if="row" class="confirm-overlay email-preview-overlay" @click.self="emit('close')">
        <div
          class="confirm-card email-preview-card" role="dialog" aria-modal="true" :aria-label="`Email: ${row.type_label}`"
          :style="{ background: 'var(--color-bg)', borderColor: 'var(--color-border)', boxShadow: 'var(--shadow-lg)' }">
          <!-- Header: what it was, to whom, when. -->
          <div class="flex items-start justify-between gap-3 mb-3">
            <div class="min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <h2 class="text-[17px] font-bold tracking-tight" style="color: var(--color-text);">{{ row.type_label }}</h2>
                <AdminStatusPill :status="emailPillKey(row.status)" />
              </div>
              <p v-if="row.subject" class="text-[13px] mt-1 break-words" style="color: var(--color-text-secondary);">{{ row.subject }}</p>
              <p class="text-[11px] mt-1 break-words" style="color: var(--color-text-tertiary);">
                To {{ row.to_name ? `${row.to_name} · ${row.to_email}` : row.to_email }} · {{ formatEmailTime(row.sent_at ?? row.created_at) }}
              </p>
            </div>
            <button
              type="button" class="inline-flex items-center justify-center size-9 -mr-2 -mt-1 rounded-full shrink-0 transition-opacity hover:opacity-70"
              style="color: var(--color-text-secondary);" aria-label="Close" @click="emit('close')">
              <UIcon name="i-lucide-x" class="size-4" />
            </button>
          </div>

          <p v-if="loading" class="text-[13px] py-10 text-center" style="color: var(--color-text-tertiary);">Loading the email…</p>

          <div
            v-else-if="error" class="rounded-xl border p-4 text-[13px]"
            :style="{ borderColor: 'var(--color-border)', color: 'var(--color-text-secondary)' }">
            {{ error }}
          </div>

          <template v-else-if="content">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 mb-3">
              <div v-if="content.html && content.text" class="flex gap-1.5" role="tablist" aria-label="Email view">
                <button
                  v-for="opt in [{ value: 'email', label: 'Email' }, { value: 'text', label: 'Plain text' }] as const" :key="opt.value"
                  type="button" role="tab" :aria-selected="view === opt.value"
                  class="standard-pill max-md:py-2! max-md:px-3.5!"
                  :style="view === opt.value ? { borderColor: 'var(--color-accent)', background: 'var(--color-accent-soft)', color: 'var(--color-accent)' } : {}"
                  @click="view = opt.value">{{ opt.label }}</button>
              </div>
              <p v-if="content.redacted" class="inline-flex items-center gap-1.5 text-[12px]" style="color: var(--color-text-secondary);">
                <UIcon name="i-lucide-shield-check" class="size-3.5 shrink-0" style="color: var(--color-success);" />
                The one-time sign-in link was removed before saving, so it can't be used from here.
              </p>
            </div>

            <iframe
              v-if="view === 'email' && content.html"
              :srcdoc="srcdoc"
              sandbox="allow-popups allow-popups-to-escape-sandbox"
              referrerpolicy="no-referrer"
              title="Email as sent"
              class="email-preview-frame w-full rounded-xl border"
              :style="{ borderColor: 'var(--color-border)' }" />
            <pre
              v-else-if="content.text"
              class="email-preview-frame w-full overflow-auto rounded-xl border p-4 text-[12px] leading-relaxed whitespace-pre-wrap break-words"
              :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-secondary)', color: 'var(--color-text)' }">{{ content.text }}</pre>
            <p v-else class="text-[13px]" style="color: var(--color-text-tertiary);">This email had no text to save.</p>

            <!-- Attachments: listed, not kept — the PDF rebuilds from its record. -->
            <div v-if="content.attachments.length" class="mt-3">
              <p class="text-[11px] font-semibold uppercase tracking-widest mb-1.5" style="color: var(--color-text-tertiary);">Attached</p>
              <ul class="space-y-1">
                <li v-for="file in content.attachments" :key="file.name" class="flex items-center gap-2 text-[12px] min-w-0" style="color: var(--color-text);">
                  <UIcon name="i-lucide-paperclip" class="size-3.5 shrink-0" style="color: var(--color-text-tertiary);" />
                  <span class="truncate">{{ file.name }}</span>
                  <span class="shrink-0 tabular-nums" style="color: var(--color-text-tertiary);">{{ formatFileSize(file.size) }}</span>
                </li>
              </ul>
              <p class="text-[11px] mt-1.5" style="color: var(--color-text-tertiary);">
                The file itself isn't kept.
                <template v-if="relatedLink">
                  <NuxtLink :to="relatedLink" class="font-medium hover:underline" style="color: var(--color-accent);" @click="emit('close')">Open the record</NuxtLink>
                  to download it again.
                </template>
              </p>
            </div>
          </template>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
/* Wide enough for a 600px email, scrolls inside once it's long. */
.email-preview-card {
  max-width: 720px;
  max-height: 90vh;
  overflow-y: auto;
}
.email-preview-frame {
  height: min(65vh, 720px);
}

/* Below md: a bottom sheet (UI-STANDARDS — mobile conventions). */
@media (max-width: 767.98px) {
  .email-preview-overlay {
    align-items: flex-end;
    padding: 0;
  }
  .email-preview-card {
    max-width: none;
    max-height: 94dvh;
    border-radius: 20px 20px 0 0;
    padding: 20px 16px calc(20px + env(safe-area-inset-bottom));
  }
  .email-preview-frame {
    height: 60dvh;
  }
}
</style>
