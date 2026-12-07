<script setup lang="ts">
import BrandMark from '~/components/shared/BrandMark.vue'
import type { MobileTab } from '~/components/admin/MobileTabBar.vue'
import { visibleAdminNav, isAdminNavActive, opensElsewhere, type NavGroup } from '~/data/adminNav'

useSeoMeta({ robots: 'noindex, nofollow' })

const profileOpen = ref(false)

// Desktop sidebar collapse → icon-only rail. Cookie-backed so it's resolved during
// SSR and the rail doesn't flash from expanded → collapsed on reload.
const sidebarCollapsed = usePrefCookie<boolean>('axn_admin_sidebar_collapsed', () => false)
const railWidth = computed(() => (sidebarCollapsed.value ? 68 : 248))

const route = useRoute()
const { logout } = useAdminAuth()

// Which release is live, for the profile menu (the phone shows it on More).
const { releaseLabel, releaseUrl } = useAppRelease()

// Light / dark toggle — flips the persisted colour-mode preference (same engine
// as the public site). @nuxt/ui swaps the `.dark` class before paint.
const colorMode = useColorMode()
const toggleDark = () => { colorMode.preference = colorMode.value === 'dark' ? 'light' : 'dark' }

// Shared /admin/me singleton — pages that also need the identity read the
// same state instead of refetching (see useAdminMe).
const { me, load: loadMe } = useAdminMe()

// Role stays undefined until Phase 0 adds it to `/admin/me`; visibleAdminNav is
// permissive meanwhile, so every group renders for the current founder.
const navGroups = computed<NavGroup[]>(() => visibleAdminNav(me.value?.role))

function groupHasActive(group: NavGroup): boolean {
  return group.items.some(item => isAdminNavActive(item, route.path))
}

// Each group is a sidebar module that opens like a dropdown, ONE at a time —
// opening one folds the rest, so the rail always fits the viewport (no long
// scroll, no "View more"). The module holding the current page opens on load
// and again on every navigation. Derived from the route, not a cookie, so SSR
// renders the same open module the client hydrates (no flash).
const activeGroup = computed(() => navGroups.value.find(groupHasActive)?.label ?? null)
const openGroup = ref<string | null>(activeGroup.value)

// Collapsed rail: no room to drop a list open inline, so a module's pages open
// in a flyout beside its icon instead — also one at a time.
const flyoutGroup = ref<string | null>(null)
function setFlyout(group: NavGroup, open: boolean): void {
  if (open) flyoutGroup.value = group.label
  else if (flyoutGroup.value === group.label) flyoutGroup.value = null
}

// ── Phone (< md): floating bottom bar + the header's section panel ──
// Dashboard, three modules (picked in Settings) and More sit in the bar;
// everything else is reached through More. The header shows the current module (tap it to drop its pages
// out of the header); the page names itself in its own title. See
// docs/frontend/ADMIN-COMPONENTS.md § Phone navigation.
const MORE_PATH = '/admin/more'
const isMorePage = computed(() => route.path === MORE_PATH)
const currentGroup = computed(() => navGroups.value.find(g => g.label === activeGroup.value) ?? null)
const currentItem = computed(() => currentGroup.value?.items.find(item => isAdminNavActive(item, route.path)) ?? null)
const sectionOpen = ref(false)

// The bar: Dashboard, the three modules picked in Settings (per device;
// utils/mobileTabs.ts), More.
const DASHBOARD_PATH = '/admin'
const { tabs: tabGroups } = useMobileTabs(navGroups)

// A module opened from More gets a back arrow to More in place of the logo —
// except the Dashboard, which is home.
const showBackToMore = computed(() =>
  !!currentGroup.value
  && !tabGroups.value.some(g => g.label === currentGroup.value!.label)
  && route.path !== DASHBOARD_PATH)

// Each module remembers the last page used in it — the full path, filters
// included — so its tab brings you back there. In memory only: a reload
// starts every tab on its module's first page.
const lastPath = ref<Record<string, string>>({})

const mobileTabs = computed<MobileTab[]>(() => {
  const onDashboard = route.path === DASHBOARD_PATH
  const tabs: MobileTab[] = [{
    label: 'Dashboard',
    icon: 'i-lucide-house',
    to: onDashboard ? route.fullPath : DASHBOARD_PATH,
    active: onDashboard,
  }]
  for (const group of tabGroups.value) {
    const active = !isMorePage.value && group.label === activeGroup.value
    // The tab you're on pops back to its list page from deeper in the module,
    // and goes nowhere (MobileTabBar scrolls to the top) when you're on it.
    let to = lastPath.value[group.label] ?? group.items[0]!.to
    if (active && currentItem.value) {
      to = route.path === currentItem.value.to ? route.fullPath : currentItem.value.to
    }
    tabs.push({ label: group.label, icon: group.icon ?? group.items[0]!.icon, to, active })
  }
  tabs.push({
    label: 'More',
    icon: 'i-lucide-layout-grid',
    to: isMorePage.value ? route.fullPath : MORE_PATH,
    active: !tabs.some(t => t.active),
  })
  return tabs
})

onMounted(loadMe)

watch(() => route.fullPath, (path) => {
  profileOpen.value = false
  flyoutGroup.value = null
  sectionOpen.value = false
  if (activeGroup.value) {
    openGroup.value = activeGroup.value
    lastPath.value = { ...lastPath.value, [activeGroup.value]: path }
  }
}, { immediate: true })

onKeyStroke('Escape', () => {
  if (profileOpen.value) profileOpen.value = false
  if (sectionOpen.value) sectionOpen.value = false
})

// Close the profile dropdown on any outside click. (A fixed inset-0 backdrop
// can't do this here: the header's backdrop-blur makes it a containing block
// for fixed descendants, so such a backdrop only spans the topbar strip.)
const profileWrap = ref<HTMLElement | null>(null)
onClickOutside(profileWrap, () => { profileOpen.value = false })

// One title for every page rendered under this layout.
// Per-page useHead calls deliberately don't set `title` so this stays.
// The admin also installs as its own app (Settings › Install the admin): its
// manifest starts at /admin and replaces the public site's (same `key`, see
// nuxt.config.ts), so adding it to a home screen opens the admin.
useHead({
  title: 'Admin Portal',
  link: [{ key: 'manifest', rel: 'manifest', href: '/favicon/admin.webmanifest' }],
  meta: [
    { name: 'apple-mobile-web-app-title', content: 'AXN Admin' },
    { name: 'apple-mobile-web-app-capable', content: 'yes' },
    { name: 'mobile-web-app-capable', content: 'yes' },
  ],
})
</script>

<template>
  <div class="admin-shell min-h-screen flex flex-col" style="background: var(--color-bg-secondary); color: var(--color-text);">
    <!-- Topbar -->
    <!-- The hairline drops while the phone's section panel is open, so the
         panel reads as one surface unrolling out of the header. -->
    <header
      class="sticky top-0 z-40 h-14 border-b backdrop-blur transition-[border-color] duration-200"
      :style="{
        background: 'var(--color-bg)',
        borderColor: sectionOpen ? 'transparent' : 'var(--color-border)',
      }"
    >
      <!-- Phone: logo (or back to More) · the module, centred · theme -->
      <div class="md:hidden h-full grid grid-cols-[1fr_auto_1fr] items-center px-2">
        <div class="flex">
          <NuxtLink v-if="showBackToMore" :to="MORE_PATH" class="admin-header-icon" aria-label="Back to More">
            <UIcon name="i-lucide-chevron-left" class="size-6" />
          </NuxtLink>
          <BrandMark v-else to="/admin" variant="mark-only" class="admin-header-icon" aria-label="Dashboard" />
        </div>
        <button
          v-if="currentGroup && !isMorePage"
          type="button"
          class="admin-section-btn"
          :aria-expanded="sectionOpen"
          aria-controls="admin-section-panel"
          @click="sectionOpen = !sectionOpen"
        >
          {{ currentGroup.label }}
          <UIcon name="i-lucide-chevron-down" class="admin-section-chevron size-4" />
        </button>
        <span v-else class="text-[17px] font-semibold tracking-tight" :style="{ color: 'var(--color-text)' }">
          {{ isMorePage ? 'More' : 'Admin' }}
        </span>
        <div class="flex justify-end">
          <button
            type="button"
            class="size-9 rounded-full inline-flex items-center justify-center border transition-colors hover:bg-(--color-bg-secondary)"
            :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-elevated)', color: 'var(--color-text-secondary)' }"
            aria-label="Toggle dark mode"
            @click="toggleDark"
          >
            <ClientOnly>
              <UIcon :name="colorMode.value === 'dark' ? 'i-fluent-weather-sunny-24-regular' : 'i-fluent-weather-moon-24-regular'" class="size-4" />
              <template #fallback>
                <span class="size-4 inline-block" />
              </template>
            </ClientOnly>
          </button>
        </div>
      </div>

      <!-- Desktop -->
      <div class="hidden md:flex h-full px-6 items-center justify-between">
        <div class="flex items-center gap-2.5">
          <!-- Collapse the sidebar to an icon-only rail. The wrapper mirrors
               the rail's 68px width (-ml-6 cancels the header's px-6) so the
               toggle sits on the same center axis as the rail icons below it. -->
          <div class="flex w-[68px] -ml-6 justify-center shrink-0">
            <button
              class="inline-flex items-center justify-center size-8 rounded-md transition-colors hover:bg-(--color-bg-secondary)"
              :style="{ color: 'var(--color-text)' }"
              :aria-pressed="sidebarCollapsed"
              :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
              @click="sidebarCollapsed = !sidebarCollapsed"
            >
              <UIcon name="i-fluent-line-horizontal-3-24-regular" class="size-5" />
            </button>
          </div>
          <BrandMark to="/admin" wordmark="Admin Portal" />
        </div>

        <div class="relative flex items-center gap-2">
          <!-- Light / dark toggle -->
          <button
            type="button"
            class="size-9 rounded-full inline-flex items-center justify-center border transition-colors hover:bg-(--color-bg-secondary)"
            :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-elevated)', color: 'var(--color-text-secondary)' }"
            aria-label="Toggle dark mode"
            @click="toggleDark"
          >
            <ClientOnly>
              <UIcon :name="colorMode.value === 'dark' ? 'i-fluent-weather-sunny-24-regular' : 'i-fluent-weather-moon-24-regular'" class="size-4" />
              <template #fallback>
                <span class="size-4 inline-block" />
              </template>
            </ClientOnly>
          </button>

          <div ref="profileWrap" class="relative">
          <button
            type="button"
            class="size-9 rounded-full inline-flex items-center justify-center border transition-colors hover:bg-(--color-bg-secondary)"
            :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-elevated)', color: 'var(--color-text-secondary)' }"
            :aria-expanded="profileOpen"
            aria-label="Account menu"
            @click="profileOpen = !profileOpen"
          >
            <UIcon name="i-lucide-user" class="size-4" />
          </button>

          <Transition name="dropdown-panel">
            <div
              v-if="profileOpen"
              class="absolute right-0 top-full mt-2 w-72 max-w-[calc(100vw-1.5rem)] z-50 rounded-xl border overflow-hidden"
              :style="{
                borderColor: 'var(--color-border)',
                background: 'var(--color-bg)',
                boxShadow: 'var(--shadow-lg)',
              }"
              role="menu"
            >
              <div class="flex flex-col items-center text-center px-4 pt-5 pb-4">
                <span
                  class="size-14 rounded-full inline-flex items-center justify-center mb-3"
                  :style="{ background: 'var(--color-accent-soft)', color: 'var(--color-accent)' }"
                >
                  <UIcon name="i-lucide-user" class="size-6" />
                </span>
                <p class="text-[14px] font-semibold tracking-tight" :style="{ color: 'var(--color-text)' }">
                  {{ me?.name ?? '—' }}
                </p>
                <p class="text-[12px] mt-0.5 break-all" :style="{ color: 'var(--color-text-tertiary)' }">
                  {{ me?.email ?? '' }}
                </p>
                <span
                  class="text-[10px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded inline-flex items-center gap-1 mt-2"
                  :style="{ color: 'var(--color-accent)', background: 'var(--color-accent-soft)' }"
                >
                  <UIcon name="i-lucide-star" class="size-3" />
                  Founder
                </span>
              </div>

              <!-- Which release is live — every deploy of main is one, tagged vX.Y.Z. -->
              <div
                class="border-t px-4 py-2.5 flex items-center justify-between gap-3 text-[11px]"
                :style="{ borderColor: 'var(--color-border)', color: 'var(--color-text-tertiary)' }"
              >
                <span class="inline-flex items-center gap-1.5">
                  <UIcon name="i-lucide-tag" class="size-3.5" />
                  Release
                </span>
                <a
                  v-if="releaseUrl" :href="releaseUrl" target="_blank" rel="noopener"
                  class="font-mono tabular-nums transition-opacity hover:opacity-70"
                  :style="{ color: 'var(--color-text-secondary)' }"
                >{{ releaseLabel }}</a>
                <span v-else class="font-mono" :style="{ color: 'var(--color-text-secondary)' }">{{ releaseLabel }}</span>
              </div>

              <NuxtLink
                to="/admin/settings"
                class="border-t w-full inline-flex items-center justify-center gap-2 py-3 text-[13px] font-medium transition-colors hover:bg-(--color-bg-secondary)"
                :style="{ borderColor: 'var(--color-border)', color: 'var(--color-text-secondary)' }"
              >
                <UIcon name="i-lucide-settings" class="size-4" />
                Settings
              </NuxtLink>

              <div class="border-t" :style="{ borderColor: 'var(--color-border)' }">
                <button
                  type="button"
                  class="w-full inline-flex items-center justify-center gap-2 py-3 text-[13px] font-medium transition-colors hover:bg-(--color-bg-secondary)"
                  :style="{ color: 'var(--color-text-secondary)' }"
                  @click="logout"
                >
                  <UIcon name="i-lucide-log-out" class="size-4" />
                  Sign out
                </button>
              </div>
            </div>
          </Transition>
          </div>
        </div>
      </div>
    </header>

    <div class="flex-1 flex">
      <!-- Sidebar (desktop) — sticks below the topbar while content scrolls -->
      <aside
        class="admin-aside hidden md:flex flex-col border-r self-start sticky overflow-hidden z-30"
        :style="{
          width: `${railWidth}px`,
          top: '3.5rem',
          height: 'calc(100vh - 3.5rem)',
          background: 'var(--color-bg)',
          borderColor: 'var(--color-border)',
        }"
      >
        <!-- Fixed inner width so items hold steady while the aside's width
             animates. One module open at a time keeps the list inside the
             viewport; overflow-y stays only as a safety net for very short
             windows (min-h-0 lets the nav shrink so it can engage). -->
        <nav
          data-lenis-prevent
          aria-label="Admin"
          class="side-nav-scroll flex-1 min-h-0 p-3 overflow-y-auto overflow-x-hidden shrink-0"
          :style="{ width: `${railWidth}px` }"
        >
          <!-- Collapsed rail: one icon per module. Hover names it; a click
               opens its pages in a flyout beside the rail (teleported past
               the rail's overflow clip). The wrapper div is the tooltip's
               trigger so it doesn't fight the popover's for the button. -->
          <div v-if="sidebarCollapsed" class="flex flex-col gap-1.5">
            <UTooltip
              v-for="group in navGroups"
              :key="group.label"
              :text="group.label"
              :disabled="flyoutGroup === group.label"
              :content="{ side: 'right', sideOffset: 10 }"
              :delay-duration="150"
              :ui="{ content: 'admin-nav-tooltip' }"
            >
              <div>
                <UPopover
                  :open="flyoutGroup === group.label"
                  :content="{ side: 'right', align: 'start', sideOffset: 10 }"
                  :ui="{ content: 'admin-nav-flyout' }"
                  @update:open="setFlyout(group, $event)"
                >
                  <button
                    type="button"
                    class="admin-nav-item w-full"
                    :style="{ justifyContent: 'center', paddingLeft: 0, paddingRight: 0 }"
                    :data-active="groupHasActive(group)"
                    :aria-label="group.label"
                  >
                    <UIcon :name="group.icon ?? group.items[0]?.icon ?? 'i-lucide-folder'" class="size-4.5 shrink-0" />
                  </button>

                  <template #content>
                    <p class="admin-nav-flyout-title">{{ group.label }}</p>
                    <AdminNavLink
                      v-for="item in group.items"
                      :key="item.to"
                      :item="item"
                      class="admin-nav-flyout-item"
                      :data-active="isAdminNavActive(item, route.path)"
                      @click="flyoutGroup = null"
                    >
                      <UIcon :name="item.icon" class="size-4 shrink-0" />
                      <span class="flex-1 min-w-0 truncate text-left">{{ item.label }}</span>
                      <UIcon v-if="opensElsewhere(item)" name="i-lucide-arrow-up-right" class="size-3.5 shrink-0 opacity-60" />
                    </AdminNavLink>
                  </template>
                </UPopover>
              </div>
            </UTooltip>
          </div>

          <!-- Expanded: module rows that open like a dropdown, one at a time. -->
          <AdminNavModules v-else v-model:open="openGroup" :groups="navGroups" />
        </nav>
      </aside>

      <!-- Phone: the current module's pages, dropped out of the header -->
      <AdminMobileSectionPanel v-model:open="sectionOpen" :group="currentGroup" />

      <!-- Main. Pages already end in pb-24 on phones, which clears the
           floating bar; this adds a little air plus any home-indicator inset. -->
      <main class="flex-1 min-w-0 max-md:pb-[calc(1rem+env(safe-area-inset-bottom))]">
        <slot />
      </main>
    </div>

    <!-- Phone: floating bottom bar (three modules + More) -->
    <AdminMobileTabBar :tabs="mobileTabs" />
  </div>
</template>

<style scoped>
/* The aside animates between the full rail and the icon-only rail. */
.admin-aside {
  transition: width 0.28s cubic-bezier(0.32, 0.72, 0, 1);
}
@media (prefers-reduced-motion: reduce) {
  .admin-aside { transition: none; }
}

/* Safety-net scroll for very short windows — slim,
   token-colored scrollbar so the rail stays quiet. */
.side-nav-scroll {
  scrollbar-width: thin;
  scrollbar-color: var(--color-border-strong) transparent;
}
.side-nav-scroll::-webkit-scrollbar { width: 6px; }
.side-nav-scroll::-webkit-scrollbar-thumb {
  background: var(--color-border-strong);
  border-radius: 9999px;
}
.side-nav-scroll::-webkit-scrollbar-track { background: transparent; }
</style>
