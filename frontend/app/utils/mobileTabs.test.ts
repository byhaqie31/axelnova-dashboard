import { describe, expect, it } from 'vitest'
import { adminNav } from '../data/adminNav'
import { MOBILE_TAB_SLOTS, defaultMobileTabs, mobileTabChoices, resolveMobileTabs } from './mobileTabs'

const labels = (picked: unknown, groups = adminNav) => resolveMobileTabs(groups, picked).map(g => g.label)

describe('mobileTabChoices', () => {
  it('leaves out Overview (the Dashboard tab) and Pages (only leaves the admin)', () => {
    const choices = mobileTabChoices(adminNav).map(g => g.label)
    expect(choices).not.toContain('Overview')
    expect(choices).not.toContain('Pages')
    expect(choices).toEqual(['Sales', 'Billing', 'Growth', 'Partners', 'Catalog', 'Workspace', 'Logs'])
  })
})

describe('resolveMobileTabs', () => {
  it('falls back to the data defaults with nothing saved', () => {
    expect(defaultMobileTabs(adminNav)).toEqual(['Sales', 'Billing', 'Growth'])
    expect(labels(null)).toEqual(['Sales', 'Billing', 'Growth'])
    expect(labels(undefined)).toEqual(['Sales', 'Billing', 'Growth'])
  })

  it('keeps the saved pick, in nav order', () => {
    expect(labels(['Logs', 'Catalog', 'Sales'])).toEqual(['Sales', 'Catalog', 'Logs'])
  })

  it('drops labels that are unknown or cannot be picked, then tops up from the defaults', () => {
    expect(labels(['Overview', 'Pages', 'Nope', 'Logs'])).toEqual(['Sales', 'Billing', 'Logs'])
  })

  it('never fills more than the slots, preferring the saved labels', () => {
    expect(labels(['Logs', 'Workspace', 'Catalog', 'Partners'])).toEqual(['Catalog', 'Workspace', 'Logs'])
    expect(labels(['Logs', 'Workspace', 'Catalog', 'Partners'])).toHaveLength(MOBILE_TAB_SLOTS)
  })

  it('ignores a garbage cookie', () => {
    expect(labels('Sales')).toEqual(['Sales', 'Billing', 'Growth'])
    expect(labels([1, null, 'Catalog'])).toEqual(['Sales', 'Billing', 'Catalog'])
  })

  it('tops up a pick hidden by the role from the other choices', () => {
    const withoutBilling = adminNav.filter(g => g.label !== 'Billing')
    expect(labels(['Billing', 'Sales', 'Growth'], withoutBilling)).toEqual(['Sales', 'Growth', 'Partners'])
  })
})
