// Email history panel helpers (app/utils/emailStatus.ts) — pure, no Nuxt runtime.
import { describe, expect, it } from 'vitest'
import {
  emailPillKey,
  emailPreviewDoc,
  emailRelatedLabel,
  emailRelatedLink,
  emailRouteLabel,
  emailRouteNote,
  formatEmailTime,
  formatFileSize,
  isEmailProblem,
  triggeredByLabel,
} from './emailStatus'

describe('emailPillKey', () => {
  it('maps each email status to its AdminStatusPill key', () => {
    expect(emailPillKey('sent')).toBe('sent')
    expect(emailPillKey('delayed')).toBe('delayed')
    // "delivered" already means an order was handed over (purple) — emails get their own green key
    expect(emailPillKey('delivered')).toBe('email_delivered')
    expect(emailPillKey('bounced')).toBe('bounced')
    expect(emailPillKey('complained')).toBe('complained')
    expect(emailPillKey('failed')).toBe('failed')
  })

  it('falls back to sent for an unknown status', () => {
    expect(emailPillKey('opened')).toBe('sent')
  })
})

describe('isEmailProblem', () => {
  it('flags bounces, spam complaints and failures only', () => {
    expect(['bounced', 'complained', 'failed'].every(isEmailProblem)).toBe(true)
    expect(['sent', 'delayed', 'delivered'].some(isEmailProblem)).toBe(false)
  })
})

describe('emailRouteNote', () => {
  it('only calls out the Hostinger backup route', () => {
    expect(emailRouteNote('hostinger')).toBe('via Hostinger backup')
    expect(emailRouteNote('resend')).toBeNull()
    expect(emailRouteNote(null)).toBeNull()
  })
})

describe('formatEmailTime', () => {
  it('reads like the emails themselves, in Malaysia time', () => {
    expect(formatEmailTime('2026-10-11T00:46:00Z')).toBe('11 Oct 2026, 8:46 am')
  })

  it('handles a missing time', () => {
    expect(formatEmailTime(null)).toBe('—')
  })
})

describe('triggeredByLabel', () => {
  it('names the person who sent it, or calls it automatic', () => {
    expect(triggeredByLabel({ id: 1, name: 'Qie' })).toBe('by Qie')
    expect(triggeredByLabel(null)).toBe('Automatic')
  })
})

describe('emailRelatedLabel / emailRelatedLink', () => {
  it('names and links a record that has an admin page', () => {
    expect(emailRelatedLabel({ type: 'invoice', id: 14 })).toBe('Invoice #14')
    expect(emailRelatedLink({ type: 'invoice', id: 14 })).toBe('/admin/invoices/14')
    expect(emailRelatedLink({ type: 'user', id: 3 })).toBe('/admin/users/3')
  })

  it('names but does not link a record without one', () => {
    expect(emailRelatedLabel({ type: 'external_account', id: 2 })).toBe('Partner account #2')
    expect(emailRelatedLink({ type: 'external_account', id: 2 })).toBeNull()
  })

  it('is null for an email about no record', () => {
    expect(emailRelatedLabel(null)).toBeNull()
    expect(emailRelatedLink(null)).toBeNull()
  })
})

describe('emailRouteLabel', () => {
  it('names each route', () => {
    expect(emailRouteLabel('resend')).toBe('Resend')
    expect(emailRouteLabel('hostinger')).toBe('Hostinger backup')
    expect(emailRouteLabel(null)).toBeNull()
  })
})

describe('emailPreviewDoc', () => {
  it('opens links in a new tab by adding a base to the head', () => {
    expect(emailPreviewDoc('<html><head><title>x</title></head><body>hi</body></html>'))
      .toBe('<html><head><base target="_blank"><title>x</title></head><body>hi</body></html>')
    expect(emailPreviewDoc('<html><head lang="en"></head></html>')).toContain('<head lang="en"><base target="_blank">')
  })

  it('prepends the base when there is no head', () => {
    expect(emailPreviewDoc('<p>hi</p>')).toBe('<base target="_blank"><p>hi</p>')
  })
})

describe('formatFileSize', () => {
  it('picks a readable unit', () => {
    expect(formatFileSize(512)).toBe('512 B')
    expect(formatFileSize(186_000)).toBe('182 KB')
    expect(formatFileSize(2_621_440)).toBe('2.5 MB')
  })
})
