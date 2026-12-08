<script setup lang="ts">
import SectionHeader from '~/components/shared/SectionHeader.vue'
import TestimonialCard from '~/components/public/TestimonialCard.vue'
import type { Testimonial } from '~/components/public/TestimonialCard.vue'

/**
 * The published-testimonial wall on the public home page. Reads the cached
 * /v1/testimonials feed — the server sends only reviews an admin published,
 * the client consented to, AND that carry the approved name + a quote, so a
 * review is never "published but hidden". Renders nothing at all when the
 * feed is empty (no broken section). Quiet cards; the hero keeps the page's
 * one signature moment.
 */
const { data } = await useFetch<{ data: Testimonial[] }>(
  `${useApiBase()}/api/v1/testimonials`,
  { key: 'public-testimonials' },
)

// Belt-and-braces only — the feed already filters (Feedback::scopeOnWall).
const testimonials = computed(() =>
  (data.value?.data ?? []).filter(t => t.praise && t.attribution_name))
</script>

<template>
  <section v-if="testimonials.length" class="max-w-7xl mx-auto px-6 py-32 reveal">
    <SectionHeader
      eyebrow="Client feedback"
      title="What clients say."
      subtitle="Straight from post-project reviews — published only with each client's permission."
    />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <TestimonialCard
        v-for="(t, i) in testimonials"
        :key="`${t.attribution_name}-${i}`"
        :testimonial="t"
        class="reveal"
      />
    </div>
  </section>
</template>
