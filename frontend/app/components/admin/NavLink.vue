<script setup lang="ts">
// One nav item as the right element: an in-admin NuxtLink, a new-tab link
// (`external`), or a button that runs its action ('team' → the Team workspace
// sign-in in a new tab). Class, data-* and listeners fall through to whichever
// renders, so the sidebar, flyout, More page and section panel style it as usual.
import type { AdminNavItem } from '~/data/adminNav'

defineProps<{ item: AdminNavItem }>()

const { jumpToTeam } = useAdminAuth()
</script>

<template>
  <button v-if="item.action === 'team'" type="button" @click="jumpToTeam">
    <slot />
  </button>
  <NuxtLink
    v-else
    :to="item.to"
    :target="item.external ? '_blank' : undefined"
    :rel="item.external ? 'noopener' : undefined"
  >
    <slot />
  </NuxtLink>
</template>
