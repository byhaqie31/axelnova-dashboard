<script setup lang="ts">
import { MAX_STARS, filledStarCount, starRatingLabel } from '~/utils/starRating'

/**
 * One testimonial card — the exact card the home page wall renders, also used
 * as the live preview on the client feedback form (/feedback/{token}) so a
 * client sees precisely what "You may publish my words" would put on the site.
 * Extra classes (the wall's `reveal`) fall through to the root <figure>.
 */
export interface Testimonial {
  attribution_name: string | null
  attribution_role: string | null
  project_label: string | null
  overall: number | null
  praise: string | null
}

const props = defineProps<{ testimonial: Testimonial }>()

const filledStars = computed(() => filledStarCount(props.testimonial.overall))
</script>

<template>
  <figure
    class="rounded-2xl border p-6 flex flex-col"
    :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-elevated)' }"
  >
    <!-- Star rating: filled stars stack the yellow fill under its edge outline
         (the edge keeps yellow legible on light surfaces — UI-STANDARDS §2);
         one label for screen readers instead of five icons. -->
    <div
      v-if="testimonial.overall != null"
      class="flex items-center gap-0.5 mb-4"
      role="img"
      :aria-label="starRatingLabel(filledStars)"
    >
      <span v-for="star in MAX_STARS" :key="star" class="relative inline-flex size-4" aria-hidden="true">
        <template v-if="star <= filledStars">
          <UIcon name="i-fluent-star-24-filled" class="absolute inset-0 size-4" :style="{ color: 'var(--color-rating)' }" />
          <UIcon name="i-fluent-star-24-regular" class="absolute inset-0 size-4" :style="{ color: 'var(--color-rating-edge)' }" />
        </template>
        <UIcon v-else name="i-fluent-star-24-regular" class="size-4" :style="{ color: 'var(--color-text-tertiary)' }" />
      </span>
    </div>
    <blockquote class="text-[15px] leading-relaxed flex-1 wrap-anywhere" :style="{ color: 'var(--color-text)' }">
      “{{ testimonial.praise }}”
    </blockquote>
    <figcaption class="mt-5 pt-4 border-t" :style="{ borderColor: 'var(--color-border)' }">
      <p class="text-[13px] font-medium" :style="{ color: 'var(--color-text)' }">{{ testimonial.attribution_name }}</p>
      <p v-if="testimonial.attribution_role || testimonial.project_label" class="text-[11px] mt-0.5" :style="{ color: 'var(--color-text-tertiary)' }">
        {{ [testimonial.attribution_role, testimonial.project_label].filter(Boolean).join(' · ') }}
      </p>
    </figcaption>
  </figure>
</template>
