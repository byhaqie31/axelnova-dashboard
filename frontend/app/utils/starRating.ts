/**
 * Star-rating maths for the testimonial card (TestimonialCard.vue): how many of
 * the five stars to fill for a review's overall score, and the single phrase
 * screen readers hear in place of the star icons.
 */
export const MAX_STARS = 5

/** Whole filled stars for a score — rounded, and clamped to 0…max. No score → 0. */
export function filledStarCount(score: number | null | undefined, max = MAX_STARS): number {
  if (score == null || Number.isNaN(score)) return 0
  return Math.min(max, Math.max(0, Math.round(score)))
}

export function starRatingLabel(filled: number, max = MAX_STARS): string {
  return `Rated ${filled} out of ${max}`
}
