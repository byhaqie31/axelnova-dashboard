// Friendly names for public page paths — the analytics page's Top pages and
// the dashboard's traffic card. Pure (no Nuxt runtime).
// Raw paths are hard to scan. Most routes title-case cleanly from their slug;
// only the ones whose slug does not say what the page is need an override.
const PAGE_LABELS: Record<string, string> = {
  '/': 'Main page',
  '/quote': 'Quote builder',
  '/partners/refer': 'Refer a project',
}

// Routes whose child segment is an opaque identifier, never a page name. The
// feedback one matters: that segment is the one-time access token from the
// client's email, so title-casing it would print a live token in the admin UI.
const PREFIX_LABELS: [string, string][] = [
  ['/feedback/', 'Feedback form'],
]

function titleCase(s: string) {
  return s.replace(/[-_]/g, ' ').replace(/\b\w/g, c => c.toUpperCase())
}

// Catch-all for ids we haven't named: long and separator-less is an identifier,
// not a slug. Real page slugs are hyphenated ("trip-money", "privacy-policy").
function looksOpaque(s: string) {
  return s.length > 20 && !s.includes('-')
}

export function pageLabel(path: string) {
  const clean = path.replace(/\/+$/, '') || '/'
  if (PAGE_LABELS[clean]) return PAGE_LABELS[clean]
  for (const [prefix, label] of PREFIX_LABELS) {
    if (clean.startsWith(prefix)) return label
  }
  const segs = clean.split('/').filter(Boolean)
  if (!segs.length) return 'Main page'
  const section = titleCase(segs[0]!)
  const tail = segs[segs.length - 1]!
  if (segs.length > 1 && looksOpaque(tail)) return section
  // Detail pages read better with their section: "Trip Money · Project".
  return segs.length > 1 ? `${titleCase(tail)} · ${section.replace(/s$/, '')}` : titleCase(tail)
}
