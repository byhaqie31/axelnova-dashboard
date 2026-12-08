// Monthly analytics formatting (app/utils/analyticsReport.ts) — pure, no Nuxt runtime.
import { describe, expect, it } from 'vitest'
import { change, formatDuration, labelEvery } from './analyticsReport'

describe('formatDuration', () => {
  it('reads like a person would say it', () => {
    expect(formatDuration(0)).toBe('0 s')
    expect(formatDuration(45)).toBe('45 s')
    expect(formatDuration(100)).toBe('1m 40s')
    expect(formatDuration(120)).toBe('2 min')
    expect(formatDuration(3900)).toBe('1h 5m')
    expect(formatDuration(7200)).toBe('2 h')
  })
})

describe('change', () => {
  it('is the rounded percent change and whether that is good', () => {
    expect(change(120, 100)).toEqual({ pct: 20, good: true })
    expect(change(80, 100)).toEqual({ pct: -20, good: false })
    expect(change(100, 100)).toEqual({ pct: 0, good: null })
  })

  it('treats a falling position as good news', () => {
    expect(change(8, 10, true)).toEqual({ pct: -20, good: true })
  })

  it('has nothing to say without a previous figure', () => {
    expect(change(10, 0)).toEqual({ pct: null, good: null })
    expect(change(null, 10)).toEqual({ pct: null, good: null })
  })
})

describe('labelEvery', () => {
  it('thins labels to fit the room', () => {
    expect(labelEvery(7, 12)).toBe(1)
    expect(labelEvery(31, 8)).toBe(4)
    expect(labelEvery(24, 6)).toBe(4)
  })
})
