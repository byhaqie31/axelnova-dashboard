<script setup lang="ts">
// The phone's floating bottom bar (layouts/admin.vue, < md): Dashboard, the
// three modules picked in Settings, and More. The layout works out where each
// tab goes (the page last used in that module, or the module's list page when
// you're deeper in it); tapping the tab you're already on just scrolls back to
// the top. See docs/frontend/ADMIN-COMPONENTS.md § Phone navigation.

export interface MobileTab {
  label: string
  icon: string
  /** Where the tab goes. Equal to the current fullPath = already there. */
  to: string
  active: boolean
}

defineProps<{ tabs: MobileTab[] }>()

const route = useRoute()
const { lenis, reduced } = useMotion()

function onTap(tab: MobileTab): void {
  if (tab.to !== route.fullPath) return
  if (lenis) lenis.scrollTo(0, reduced ? { immediate: true } : { duration: 0.5 })
  else window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' })
}
</script>

<template>
  <!-- md:hidden sits on a plain wrapper: .admin-tabbar sets `display`, and an
       unlayered main.css rule beats Tailwind's layered md:hidden, so on the bar
       itself it would never hide on desktop. -->
  <div class="md:hidden">
    <nav class="admin-tabbar" aria-label="Sections">
      <NuxtLink
        v-for="tab in tabs"
        :key="tab.label"
        :to="tab.to"
        class="admin-tab"
        :data-active="tab.active"
        :aria-current="tab.active ? 'true' : undefined"
        @click="onTap(tab)"
      >
        <UIcon :name="tab.icon" class="size-5.5 shrink-0" />
        <span>{{ tab.label }}</span>
      </NuxtLink>
    </nav>
  </div>
</template>
