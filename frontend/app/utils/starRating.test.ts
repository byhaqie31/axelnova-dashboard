import { describe, expect, it } from 'vitest'
import { MAX_STARS, filledStarCount, starRatingLabel } from './starRating'

describe('filledStarCount', () => {
  it('fills one star per point of a whole 1–5 score', () => {
    expect([1, 2, 3, 4, 5].map(score => filledStarCount(score))).toEqual([1, 2, 3, 4, 5])
  })

  it('rounds a fractional score to whole stars', () => {
    expect(filledStarCount(3.6)).toBe(4)
    expect(filledStarCount(4.4)).toBe(4)
  })

  it('never fills fewer than none or more than the scale holds', () => {
    expect(filledStarCount(0)).toBe(0)
    expect(filledStarCount(-2)).toBe(0)
    expect(filledStarCount(9)).toBe(MAX_STARS)
  })

  it('fills nothing when there is no score', () => {
    expect(filledStarCount(null)).toBe(0)
    expect(filledStarCount(undefined)).toBe(0)
  })
})

describe('starRatingLabel', () => {
  it('reads the rating as one phrase for screen readers', () => {
    expect(starRatingLabel(5)).toBe('Rated 5 out of 5')
    expect(starRatingLabel(filledStarCount(3.6))).toBe('Rated 4 out of 5')
  })
})
