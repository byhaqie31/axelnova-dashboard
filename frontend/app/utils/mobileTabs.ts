// Which modules sit in the phone's bottom bar, between its fixed Dashboard and
// More tabs (layouts/admin.vue). The founder picks them in Settings; the pick
// is saved per device (composables/useMobileTabs.ts) and resolved here, so a
// stale or hand-edited cookie can never break the bar. Pure — vitest-covered.
import type { NavGroup } from '../data/adminNav'

/** Module slots in the bar (Dashboard + these + More = five tabs). */
export const MOBILE_TAB_SLOTS = 3

/** Modules that may be picked, in nav order. */
export function mobileTabChoices(groups: NavGroup[]): NavGroup[] {
  return groups.filter(group => !group.noMobileTab)
}

/** The data default: the modules marked `mobileTab`. */
export function defaultMobileTabs(groups: NavGroup[]): string[] {
  return groups.filter(group => group.mobileTab).map(group => group.label)
}

/**
 * The modules in the bar, in nav order. The saved pick wins; labels that are
 * unknown, can't be picked or are hidden by the role are dropped, and any
 * empty slot is topped up from the defaults, then from the other choices — so
 * the bar always has MOBILE_TAB_SLOTS modules (fewer only if fewer exist).
 */
export function resolveMobileTabs(groups: NavGroup[], picked: unknown): NavGroup[] {
  const choices = mobileTabChoices(groups)
  const saved = Array.isArray(picked) ? picked.filter((label): label is string => typeof label === 'string') : []
  const wanted = [...new Set([...saved, ...defaultMobileTabs(groups), ...choices.map(group => group.label)])]
    .filter(label => choices.some(group => group.label === label))
    .slice(0, MOBILE_TAB_SLOTS)
  return choices.filter(group => wanted.includes(group.label))
}
