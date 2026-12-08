<script setup lang="ts">
// Settings (/admin/settings) — preferences for this device, reached from the
// desktop profile menu and the phone's More page:
// - Phone bottom bar: the three modules between Dashboard and More
//   (composables/useMobileTabs.ts, resolved by utils/mobileTabs.ts).
// - Install the admin: put it on the home screen as its own app
//   (composables/useInstallApp.ts, public/favicon/admin.webmanifest).
// See docs/frontend/ADMIN-COMPONENTS.md § Settings.
import { visibleAdminNav, type NavGroup } from '~/data/adminNav'
import { MOBILE_TAB_SLOTS, defaultMobileTabs, mobileTabChoices } from '~/utils/mobileTabs'

definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

const { me } = useAdminMe()
const groups = computed<NavGroup[]>(() => visibleAdminNav(me.value?.role))
const choices = computed(() => mobileTabChoices(groups.value))
const { tabs, save } = useMobileTabs(groups)

// A working copy of the pick. Turning a module off leaves a slot to fill and
// saves nothing, so the bar never drops to two; filling the last slot saves.
const draft = ref<string[]>(tabs.value.map(g => g.label))
watch(tabs, (next) => {
  if (draft.value.length === MOBILE_TAB_SLOTS) draft.value = next.map(g => g.label)
})

const isPicked = (label: string) => draft.value.includes(label)
const full = computed(() => draft.value.length >= MOBILE_TAB_SLOTS)
const left = computed(() => MOBILE_TAB_SLOTS - draft.value.length)
const isDefault = computed(() => {
  const defaults = defaultMobileTabs(groups.value)
  return full.value && defaults.every(label => draft.value.includes(label))
})

function toggle(label: string): void {
  if (isPicked(label)) {
    draft.value = draft.value.filter(l => l !== label)
    return
  }
  if (full.value) return
  draft.value = [...draft.value, label]
  if (draft.value.length === MOBILE_TAB_SLOTS) save(draft.value)
}

function reset(): void {
  save(null)
  draft.value = tabs.value.map(g => g.label)
}

// The bar as it will look: Dashboard, the picks in nav order (an empty slot
// until it's filled), More.
const previewSlots = computed(() => {
  const picked = choices.value.filter(g => isPicked(g.label))
  return [...picked, ...Array.from({ length: Math.max(0, left.value) }, () => null)]
})

const { standalone, ios, canPrompt, installed, install } = useInstallApp()
</script>

<template>
  <div class="max-w-3xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">
    <div class="mb-6 md:mb-8">
      <h1 class="text-[24px] md:text-[28px] font-bold tracking-tight" style="color: var(--color-text);">Settings</h1>
      <p class="text-[14px] mt-1" style="color: var(--color-text-secondary);">
        For this device: the phone's bottom bar, and installing the admin as an app.
      </p>
    </div>

    <div class="space-y-6">
      <!-- Phone bottom bar -->
      <section class="rounded-2xl border p-6 max-md:p-4" :style="{ background: 'var(--color-bg-elevated)', borderColor: 'var(--color-border)' }">
        <div class="flex items-start justify-between gap-4">
          <div class="min-w-0">
            <h2 class="text-[16px] font-semibold tracking-tight" :style="{ color: 'var(--color-text)' }">Phone bottom bar</h2>
            <p class="text-[13px] mt-1" :style="{ color: 'var(--color-text-secondary)' }">
              Dashboard and More are always there. Pick the three sections in between. It's saved on this device, so choose them on your phone.
            </p>
          </div>
          <button
            v-if="!isDefault"
            type="button"
            class="shrink-0 text-[13px] font-medium transition-opacity hover:opacity-70"
            :style="{ color: 'var(--color-accent)' }"
            @click="reset"
          >
            Reset
          </button>
        </div>

        <div class="mt-5 rounded-2xl px-3 py-4" :style="{ background: 'var(--color-bg-secondary)' }">
          <div class="admin-tabbar admin-tabbar-preview" aria-hidden="true">
            <span class="admin-tab" data-active="true">
              <UIcon name="i-lucide-house" class="size-5.5 shrink-0" />
              <span>Dashboard</span>
            </span>
            <span
              v-for="(slot, i) in previewSlots"
              :key="slot?.label ?? `empty-${i}`"
              class="admin-tab"
              :data-empty="!slot"
            >
              <UIcon :name="slot ? (slot.icon ?? slot.items[0]!.icon) : 'i-lucide-circle-dashed'" class="size-5.5 shrink-0" />
              <span>{{ slot ? slot.label : 'Empty' }}</span>
            </span>
            <span class="admin-tab">
              <UIcon name="i-lucide-layout-grid" class="size-5.5 shrink-0" />
              <span>More</span>
            </span>
          </div>
        </div>

        <p class="mt-4 text-[12px] inline-flex items-center gap-1.5" :style="{ color: full ? 'var(--color-text-tertiary)' : 'var(--color-accent)' }" aria-live="polite">
          <UIcon :name="full ? 'i-lucide-check' : 'i-lucide-circle-dashed'" class="size-3.5" />
          <template v-if="full">Saved on this device. Turn one off to swap it for another.</template>
          <template v-else>Pick {{ left }} more to save.</template>
        </p>

        <div class="mt-3 space-y-2">
          <button
            v-for="group in choices"
            :key="group.label"
            type="button"
            class="w-full flex items-center gap-3 rounded-lg border px-4 py-3 transition-all text-left disabled:cursor-not-allowed disabled:opacity-50"
            :style="isPicked(group.label)
              ? { borderColor: 'var(--color-accent)', background: 'var(--color-bg-elevated)' }
              : { borderColor: 'var(--color-border)', background: 'var(--color-bg)' }"
            :disabled="!isPicked(group.label) && full"
            :aria-pressed="isPicked(group.label)"
            @click="toggle(group.label)"
          >
            <span
              class="size-9 rounded-lg flex items-center justify-center shrink-0 transition-colors"
              :style="isPicked(group.label)
                ? { background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }
                : { background: 'var(--color-bg-elevated)', color: 'var(--color-text-tertiary)' }"
            >
              <UIcon :name="group.icon ?? group.items[0]!.icon" class="size-4" />
            </span>
            <span class="flex-1 min-w-0">
              <span class="block text-[13px] font-medium" :style="{ color: isPicked(group.label) ? 'var(--color-text)' : 'var(--color-text-tertiary)' }">
                {{ group.label }}
              </span>
              <span class="block text-[11px] truncate" :style="{ color: 'var(--color-text-tertiary)' }">
                {{ group.items.map(item => item.label).join(' · ') }}
              </span>
            </span>
            <span
              class="relative inline-block rounded-full transition-colors shrink-0"
              :style="{ background: isPicked(group.label) ? 'var(--color-accent)' : 'var(--color-switch-off-track)', height: '1.25rem', width: '2.25rem' }"
            >
              <span class="absolute top-0.5 size-4 rounded-full bg-white shadow transition-all" :style="{ left: isPicked(group.label) ? '1.125rem' : '0.125rem' }" />
            </span>
          </button>
        </div>
      </section>

      <!-- Install the admin -->
      <section class="rounded-2xl border p-6 max-md:p-4" :style="{ background: 'var(--color-bg-elevated)', borderColor: 'var(--color-border)' }">
        <h2 class="text-[16px] font-semibold tracking-tight" :style="{ color: 'var(--color-text)' }">Install the admin</h2>
        <p class="text-[13px] mt-1" :style="{ color: 'var(--color-text-secondary)' }">
          Put it on your home screen. It opens straight to the Dashboard, full screen, without the browser around it.
        </p>

        <ClientOnly>
          <p v-if="standalone" class="mt-4 text-[14px] inline-flex items-center gap-2" :style="{ color: 'var(--color-text)' }">
            <UIcon name="i-lucide-circle-check" class="size-4.5" :style="{ color: 'var(--color-accent)' }" />
            You're using the installed app.
          </p>
          <p v-else-if="installed" class="mt-4 text-[14px] inline-flex items-center gap-2" :style="{ color: 'var(--color-text)' }">
            <UIcon name="i-lucide-circle-check" class="size-4.5" :style="{ color: 'var(--color-accent)' }" />
            Installed. Open it from your home screen or app list.
          </p>
          <div v-else-if="canPrompt" class="mt-4">
            <button type="button" class="btn-pill btn-pill-primary max-md:w-full" @click="install">
              <UIcon name="i-lucide-download" class="size-4" />
              Install app
            </button>
          </div>
          <ol v-else-if="ios" class="mt-4 space-y-2.5 text-[14px]" :style="{ color: 'var(--color-text)' }">
            <li class="flex items-center gap-3">
              <span class="install-step">1</span>
              <span>In Safari, tap Share <UIcon name="i-lucide-share" class="size-4 align-[-3px]" :style="{ color: 'var(--color-accent)' }" /></span>
            </li>
            <li class="flex items-center gap-3">
              <span class="install-step">2</span>
              <span>Choose Add to Home Screen <UIcon name="i-lucide-square-plus" class="size-4 align-[-3px]" :style="{ color: 'var(--color-text-secondary)' }" /></span>
            </li>
            <li class="flex items-center gap-3">
              <span class="install-step">3</span>
              <span>Tap Add. The admin gets its own icon.</span>
            </li>
          </ol>
          <p v-else class="mt-4 text-[14px] leading-relaxed" :style="{ color: 'var(--color-text-secondary)' }">
            In Chrome or Edge, open the browser menu and choose <span class="font-medium" :style="{ color: 'var(--color-text)' }">Install app</span>
            (on Android it can say <span class="font-medium" :style="{ color: 'var(--color-text)' }">Add to Home screen</span>).
            In Safari on a Mac, choose File › Add to Dock.
          </p>
          <template #fallback>
            <div class="mt-4 h-11" />
          </template>
        </ClientOnly>
      </section>
    </div>
  </div>
</template>

<style scoped>
.install-step {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  flex: none;
  border-radius: 9999px;
  background: var(--color-accent-soft);
  color: var(--color-accent);
  font-size: 12px;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}
</style>
