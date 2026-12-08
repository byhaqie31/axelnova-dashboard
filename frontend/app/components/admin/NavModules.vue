<script setup lang="ts">
// Sidebar modules (layouts/admin.vue — the expanded desktop rail).
// Each nav group is one module row; clicking it opens its pages below like a
// dropdown. Only one module is open at a time — the parent owns that single
// `open` label — so opening one folds the rest and the list always fits the
// viewport. See docs/frontend/ADMIN-COMPONENTS.md § Sidebar modules.
import { isAdminNavActive, opensElsewhere, type NavGroup } from '~/data/adminNav'

defineProps<{ groups: NavGroup[] }>()

/** Label of the open module; null = every module folded. */
const open = defineModel<string | null>('open', { required: true })

const route = useRoute()

const isOpen = (group: NavGroup) => open.value === group.label
const holdsActive = (group: NavGroup) => group.items.some(item => isAdminNavActive(item, route.path))

function toggle(group: NavGroup): void {
  open.value = isOpen(group) ? null : group.label
}
</script>

<template>
  <div class="flex flex-col gap-0.5">
    <div v-for="group in groups" :key="group.label">
      <button
        type="button"
        class="admin-nav-module"
        :data-open="isOpen(group)"
        :data-current="holdsActive(group)"
        :aria-expanded="isOpen(group)"
        @click="toggle(group)"
      >
        <UIcon :name="group.icon ?? group.items[0]?.icon ?? 'i-lucide-folder'" class="admin-nav-module-icon size-4.5 shrink-0" />
        <span class="flex-1 min-w-0 truncate text-left">{{ group.label }}</span>
        <UIcon name="i-lucide-chevron-down" class="admin-nav-module-chevron size-3.5 shrink-0" />
      </button>

      <!-- Folded panels stay in the DOM (so the height can animate) but are
           inert: their links drop out of the tab order until opened. -->
      <div class="admin-nav-panel" :data-open="isOpen(group)" :inert="!isOpen(group)">
        <div class="admin-nav-panel-clip">
          <div class="admin-nav-panel-list">
            <AdminNavLink
              v-for="item in group.items"
              :key="item.to"
              :item="item"
              class="admin-nav-subitem"
              :data-active="isAdminNavActive(item, route.path)"
            >
              <span class="flex-1 min-w-0 truncate text-left">{{ item.label }}</span>
              <UIcon v-if="opensElsewhere(item)" name="i-lucide-arrow-up-right" class="size-3.5 shrink-0 opacity-60" />
            </AdminNavLink>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
