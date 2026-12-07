<script setup lang="ts">
// The current module's pages, dropped out of the phone header when its centred
// section name is tapped (layouts/admin.vue, < md). Rendered outside the
// sticky header: the header's backdrop-blur would otherwise become the
// containing block for these fixed layers. Closes on a page tap, the grabber,
// the dimmed area, Esc or any navigation (the layout watches the route).
import { isAdminNavActive, type NavGroup } from '~/data/adminNav'

defineProps<{ group: NavGroup | null }>()

const open = defineModel<boolean>('open', { required: true })

const route = useRoute()
</script>

<template>
  <Transition name="admin-scrim">
    <div v-if="open && group" class="admin-drop-scrim md:hidden" aria-hidden="true" @click="open = false" />
  </Transition>
  <Transition name="admin-drop">
    <nav
      v-if="open && group"
      id="admin-section-panel"
      class="admin-drop md:hidden"
      :aria-label="`${group.label} pages`"
    >
      <NuxtLink
        v-for="item in group.items"
        :key="item.to"
        :to="item.to"
        class="admin-menu-row"
        :data-active="isAdminNavActive(item, route.path)"
        @click="open = false"
      >
        <span class="admin-menu-row-icon"><UIcon :name="item.icon" class="size-4.5" /></span>
        <span class="flex-1 min-w-0 truncate">{{ item.label }}</span>
        <UIcon v-if="isAdminNavActive(item, route.path)" name="i-lucide-check" class="admin-menu-row-trail size-4.5" />
      </NuxtLink>
      <button type="button" class="admin-drop-grabber" aria-label="Close" @click="open = false" />
    </nav>
  </Transition>
</template>

<style scoped>
/* The panel unrolls downward out of the header: a clip from the top edge plus
   a short settle, exponential ease-out; it rolls back up faster on close. */
.admin-drop-enter-active { animation: admin-drop-down 0.32s cubic-bezier(0.16, 1, 0.3, 1); }
.admin-drop-leave-active { animation: admin-drop-down 0.18s cubic-bezier(0.4, 0, 1, 1) reverse; }
@keyframes admin-drop-down {
  from {
    clip-path: inset(0 0 100% 0 round 0 0 26px 26px);
    transform: translateY(-10px);
  }
  to {
    clip-path: inset(0 0 0 0 round 0 0 26px 26px);
    transform: none;
  }
}
.admin-scrim-enter-active,
.admin-scrim-leave-active { transition: opacity 0.2s ease; }
.admin-scrim-enter-from,
.admin-scrim-leave-to { opacity: 0; }

@media (prefers-reduced-motion: reduce) {
  .admin-drop-enter-active,
  .admin-drop-leave-active { animation: none; }
  .admin-scrim-enter-active,
  .admin-scrim-leave-active { transition: none; }
}
</style>
