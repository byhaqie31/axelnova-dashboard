<script setup lang="ts">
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

defineProps<{ testimonial: Testimonial }>()
</script>

<template>
  <figure
    class="rounded-2xl border p-6 flex flex-col"
    :style="{ borderColor: 'var(--color-border)', background: 'var(--color-bg-elevated)' }"
  >
    <div v-if="testimonial.overall != null" class="flex items-center gap-1.5 mb-4">
      <UIcon name="i-lucide-star" class="size-3.5" :style="{ color: 'var(--color-accent)' }" />
      <span class="font-mono text-[12px] font-medium tabular-nums" :style="{ color: 'var(--color-text-secondary)' }">
        {{ testimonial.overall }}/5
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
