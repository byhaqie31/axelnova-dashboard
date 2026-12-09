<script setup lang="ts">
// The admin home. On top, the money strip (contracted / collected /
// outstanding, overdue flagged). Under it a grid of cards: left, the Overview
// list (where the money is, then sales and website figures); right, "What's
// next" — what needs doing, most urgent first — over the Traffic card (with
// its shortcuts into analytics) and the latest inquiries. On a phone "What's
// next" comes before the Overview. Each card loads on its own, so a slow one
// never holds up the rest; every card shows the same skeleton while it waits.
import type { DashboardCounts, OrdersStats } from '~/utils/dashboard'
import { MOTION } from '~/utils/motion'

definePageMeta({ layout: 'admin', middleware: 'admin-auth' })

const { apiFetch } = useAdminAuth()
const motion = useMotion()

const counts = ref<DashboardCounts | null>(null)
const stats = ref<OrdersStats | null>(null)
const error = ref('')

async function load() {
  await Promise.all([
    apiFetch<DashboardCounts>('/api/v1/admin/dashboard/counts')
      .then((c) => { counts.value = c })
      .catch(() => { error.value = 'Failed to load the overview. Check your session.' }),
    // Money roll-up — best-effort; the overview shows — until it lands.
    apiFetch<OrdersStats>('/api/v1/admin/orders/stats')
      .then((s) => { stats.value = s })
      .catch(() => {}),
  ])
}

const today = new Date().toLocaleDateString('en-MY', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'Asia/Kuala_Lumpur' })

const grid = ref<HTMLElement | null>(null)

onMounted(() => {
  load()

  // Staggered card entrance — once per navigation, dashboard register.
  const { gsap, reduced } = motion
  const cards = Array.from(grid.value?.querySelectorAll('.dash-card') ?? [])
  if (reduced || !cards.length) return
  gsap.fromTo(cards,
    { opacity: 0, y: 12 },
    { opacity: 1, y: 0, duration: 0.4, ease: MOTION.ease.out, stagger: MOTION.stagger.tight, clearProps: 'opacity,transform' },
  )
})
</script>

<template>
  <div class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 md:pt-10 pb-24 md:pb-32">
    <div class="flex items-end justify-between flex-wrap gap-4 mb-6 md:mb-8">
      <div>
        <h1 class="text-[24px] md:text-[28px] font-bold tracking-tight" style="color: var(--color-text);">Dashboard</h1>
        <p class="text-[14px] mt-1" style="color: var(--color-text-secondary);">{{ today }}</p>
      </div>
      <div class="flex items-center gap-2 max-sm:w-full">
        <NuxtLink to="/admin/payments/new" class="btn-pill btn-pill-ghost text-[13px] max-sm:flex-1">
          <UIcon name="i-lucide-wallet" class="size-4" />
          Record payment
        </NuxtLink>
        <NuxtLink to="/admin/quotations/new" class="btn-pill btn-pill-primary text-[13px] max-sm:flex-1">
          <UIcon name="i-lucide-plus" class="size-4" />
          New quotation
        </NuxtLink>
      </div>
    </div>

    <p v-if="error" class="mb-6 text-[13px]" style="color: var(--color-danger);">{{ error }}</p>

    <div ref="grid" class="grid lg:grid-cols-12 gap-4">
      <AdminDashboardMoneyStrip :counts="counts" :stats="stats" class="order-0 lg:col-span-12" />

      <!-- Phone: What's next first, then the overview. -->
      <!-- The grid stretches the Overview to the right column's full height, so both columns end on one line. -->
      <AdminDashboardOverview :counts="counts" :stats="stats" class="order-2 lg:order-1 lg:col-span-4" />

      <div class="order-1 lg:order-2 lg:col-span-8 grid gap-4 min-w-0">
        <AdminDashboardWhatsNext />
        <div class="grid md:grid-cols-2 gap-4">
          <AdminDashboardTraffic />
          <AdminDashboardRecentInquiries />
        </div>
      </div>
    </div>
  </div>
</template>
