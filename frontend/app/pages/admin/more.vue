<script setup lang="ts">
// More (/admin/more) — the phone's full menu, opened from the bottom bar's
// More tab (layouts/admin.vue): a page search, the account and Settings (the
// phone header has no profile button), every module and page — Pages included,
// whose links open in a new tab — and Sign out. It also works on a desktop,
// where the sidebar already does this job.
// See docs/frontend/ADMIN-COMPONENTS.md § Phone navigation.
import { visibleAdminNav, opensElsewhere, type NavGroup } from '~/data/adminNav'

definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

const { logout } = useAdminAuth()
const { me } = useAdminMe()
const { releaseLabel, releaseUrl } = useAppRelease()

const query = ref('')
const needle = computed(() => query.value.trim().toLowerCase())

// A module whose own name matches keeps all its pages; otherwise only the
// pages whose name matches survive, and empty modules drop out.
const groups = computed<NavGroup[]>(() => {
  const all = visibleAdminNav(me.value?.role)
  if (!needle.value) return all
  return all
    .map(group => group.label.toLowerCase().includes(needle.value)
      ? group
      : { ...group, items: group.items.filter(item => item.label.toLowerCase().includes(needle.value)) })
    .filter(group => group.items.length > 0)
})
</script>

<template>
  <div class="max-w-xl mx-auto px-4 sm:px-6 pt-5 md:pt-10 pb-24 md:pb-32">
    <h1 class="sr-only">More</h1>

    <label class="admin-search">
      <UIcon name="i-lucide-search" class="size-4.5 shrink-0" />
      <input
        v-model="query"
        type="search"
        placeholder="Search pages"
        aria-label="Search pages"
        autocomplete="off"
        enterkeyhint="search"
      >
    </label>

    <!-- Account — stands in for the desktop profile menu. -->
    <div
      v-if="!needle"
      class="mt-4 flex items-center gap-3 rounded-2xl border p-3.5"
      :style="{ background: 'var(--color-bg)', borderColor: 'var(--color-border)' }"
    >
      <span
        class="size-11.5 shrink-0 rounded-full inline-flex items-center justify-center"
        :style="{ background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }"
      >
        <UIcon name="i-lucide-user" class="size-5.5" />
      </span>
      <div class="min-w-0">
        <p class="text-[16px] font-semibold tracking-tight truncate" :style="{ color: 'var(--color-text)' }">
          {{ me?.name ?? '—' }}
        </p>
        <p class="text-[13px] truncate" :style="{ color: 'var(--color-text-tertiary)' }">{{ me?.email ?? '' }}</p>
        <span
          class="text-[10px] font-semibold uppercase tracking-wider px-1.5 py-0.5 rounded inline-flex items-center gap-1 mt-1.5"
          :style="{ color: 'var(--color-accent)', background: 'var(--color-accent-soft)' }"
        >
          <UIcon name="i-lucide-star" class="size-3" />
          Founder
        </span>
      </div>
    </div>

    <div v-if="!needle" class="admin-menu-list mt-3">
      <NuxtLink to="/admin/settings" class="admin-menu-row">
        <span class="admin-menu-row-icon"><UIcon name="i-lucide-settings" class="size-4.5" /></span>
        <span class="flex-1 min-w-0 truncate">Settings</span>
        <UIcon name="i-lucide-chevron-right" class="admin-menu-row-trail size-4" />
      </NuxtLink>
    </div>

    <section v-for="group in groups" :key="group.label" class="mt-6">
      <h2 class="admin-menu-label">{{ group.label }}</h2>
      <div class="admin-menu-list">
        <AdminNavLink v-for="item in group.items" :key="item.to" :item="item" class="admin-menu-row">
          <span class="admin-menu-row-icon"><UIcon :name="item.icon" class="size-4.5" /></span>
          <span class="flex-1 min-w-0 truncate">{{ item.label }}</span>
          <UIcon
            :name="opensElsewhere(item) ? 'i-lucide-arrow-up-right' : 'i-lucide-chevron-right'"
            class="admin-menu-row-trail size-4"
          />
        </AdminNavLink>
      </div>
    </section>

    <p v-if="needle && !groups.length" class="mt-10 text-center text-[14px]" :style="{ color: 'var(--color-text-secondary)' }">
      No page called “{{ query.trim() }}”.
    </p>

    <template v-if="!needle">
      <div class="admin-menu-list mt-6">
        <button type="button" class="admin-menu-row admin-menu-row-danger" @click="logout">
          <UIcon name="i-lucide-log-out" class="size-4.5" />
          Sign out
        </button>
      </div>

      <!-- Which release is live — every deploy of main is one, tagged vX.Y.Z. -->
      <p class="mt-4 text-center text-[12px] font-mono" :style="{ color: 'var(--color-text-tertiary)' }">
        <a
          v-if="releaseUrl" :href="releaseUrl" target="_blank" rel="noopener"
          class="tabular-nums transition-opacity hover:opacity-70"
        >{{ releaseLabel }}</a>
        <span v-else>{{ releaseLabel }}</span>
      </p>
    </template>
  </div>
</template>
