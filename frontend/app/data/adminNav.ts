// Admin sidebar information architecture. Grouped by workflow — originally
// Phase 3a of the dashboard revamp (see docs/global/DASHBOARD-REVAMP-PLAN.md),
// regrouped by Task 1 of the portal & workspace restructure
// (see .superpowers/sdd/portal-restructure-plan.md), and since 2026-12 each
// section is a sidebar module that opens like a dropdown (layouts/admin.vue;
// docs/frontend/ADMIN-COMPONENTS.md § Sidebar modules). Roles are carried as
// metadata now so Phase 0 (RBAC) can filter without re-touching this file;
// until a role is wired through `/admin/me`, `visibleAdminNav()` is permissive.

export type Role = 'founder' | 'marketer' | 'engineer' | 'collaborator'

export interface AdminNavItem {
  to: string
  label: string
  icon: string
  matchPrefix?: string
  roles?: Role[]
  /** Opens outside the admin, in a new tab (the Pages module). */
  external?: boolean
  /** Runs an action instead of navigating: 'team' signs in to the Team
   *  workspace in a new tab (useAdminAuth().jumpToTeam). */
  action?: 'team'
}

export interface NavGroup {
  label: string
  /** The module's own icon. The admin sidebar renders each group as one
   *  module row that opens like a dropdown (one open at a time), so every
   *  admin group sets this; the team sidebar still uses plain section labels
   *  and leaves it out. */
  icon?: string
  /** A default pick for the phone's bottom bar (the sections the founder works
   *  in most from a phone). Settings can swap the picks per device — see
   *  utils/mobileTabs.ts. */
  mobileTab?: boolean
  /** Can't be picked for the bottom bar: Overview (the bar's own Dashboard
   *  tab covers it) and Pages (it only leaves the admin). */
  noMobileTab?: boolean
  roles?: Role[]
  items: AdminNavItem[]
}

export const adminNav: NavGroup[] = [
  {
    label: 'Overview',
    icon: 'i-lucide-house',
    noMobileTab: true,
    items: [
      { to: '/admin', label: 'Dashboard', icon: 'i-lucide-house' },
      { to: '/admin/mockups', label: 'Mockups', icon: 'i-lucide-monitor-smartphone', matchPrefix: '/admin/mockups' },
      // Moved up from Workspace (Dec 2026). Founder-only like the group it
      // left, now that Overview itself carries no role.
      { to: '/admin/announcements', label: 'Announcements', icon: 'i-lucide-radio', matchPrefix: '/admin/announcements', roles: ['founder'] },
    ],
  },
  {
    label: 'Sales',
    icon: 'i-lucide-hand-coins',
    mobileTab: true,
    items: [
      { to: '/admin/inquiries', label: 'Inquiries', icon: 'i-lucide-inbox', matchPrefix: '/admin/inquiries' },
      { to: '/admin/quotations', label: 'Quotations', icon: 'i-lucide-file-text', matchPrefix: '/admin/quotations' },
      { to: '/admin/orders', label: 'Orders', icon: 'i-lucide-package-check', matchPrefix: '/admin/orders' },
      { to: '/admin/clients', label: 'Clients', icon: 'i-lucide-users', matchPrefix: '/admin/clients' },
    ],
  },
  {
    label: 'Billing',
    icon: 'i-lucide-credit-card',
    mobileTab: true,
    items: [
      { to: '/admin/invoices', label: 'Invoices', icon: 'i-lucide-receipt-text', matchPrefix: '/admin/invoices' },
      { to: '/admin/payments', label: 'Payments', icon: 'i-lucide-wallet', matchPrefix: '/admin/payments' },
      // Monthly booked-vs-collected reporting, derived from the ledger.
      { to: '/admin/revenue', label: 'Revenue', icon: 'i-lucide-chart-column', matchPrefix: '/admin/revenue' },
    ],
  },
  {
    label: 'Growth',
    icon: 'i-lucide-trending-up',
    mobileTab: true,
    items: [
      { to: '/admin/analytics', label: 'Analytics', icon: 'i-lucide-chart-line', matchPrefix: '/admin/analytics' },
      // Marketing-spend ledger (Phase 5, record-only) — founder sees all.
      { to: '/admin/spending', label: 'Spending', icon: 'i-lucide-receipt', matchPrefix: '/admin/spending' },
      // Feedback & reviews — request/log client feedback, moderate the wall.
      { to: '/admin/feedback', label: 'Feedback', icon: 'i-lucide-message-circle-heart', matchPrefix: '/admin/feedback' },
    ],
  },
  {
    // External-relationship surfaces — referrers and investors both live here.
    // Referrals moved out of Growth; Investors moved out of Business/Workspace.
    label: 'Partners',
    icon: 'i-lucide-heart-handshake',
    items: [
      { to: '/admin/referrals', label: 'Referrals', icon: 'i-lucide-share-2', matchPrefix: '/admin/referrals' },
      // Studio partners (/collaborations): profile, shared projects, their leads.
      { to: '/admin/collaborations', label: 'Collaborations', icon: 'i-lucide-combine', matchPrefix: '/admin/collaborations' },
      { to: '/admin/investors', label: 'Investors', icon: 'i-lucide-handshake', matchPrefix: '/admin/investors', roles: ['founder'] },
    ],
  },
  {
    label: 'Catalog',
    icon: 'i-lucide-store',
    items: [
      { to: '/admin/services', label: 'Services', icon: 'i-lucide-briefcase-business', matchPrefix: '/admin/services' },
      { to: '/admin/projects', label: 'Projects', icon: 'i-lucide-folder-kanban', matchPrefix: '/admin/projects' },
      { to: '/admin/blog', label: 'Blog', icon: 'i-lucide-newspaper', matchPrefix: '/admin/blog' },
    ],
  },
  {
    // Renamed from "Business" (Task 1 of the portal restructure) — internal
    // team/ops surfaces. Investors moved out to Partners above.
    label: 'Workspace',
    icon: 'i-lucide-building-2',
    roles: ['founder'],
    items: [
      // Team provisioning (Task 8) — create/edit/deactivate teammates, set the
      // monthly allowance. Founder-only.
      { to: '/admin/users', label: 'Users', icon: 'i-lucide-user-cog', matchPrefix: '/admin/users', roles: ['founder'] },
      // Payroll ledger (Phase 5 / Task 7, record-only) — founder-only; everyone
      // else reads their own payslips on /team.
      { to: '/admin/payroll', label: 'Payroll', icon: 'i-lucide-banknote', matchPrefix: '/admin/payroll', roles: ['founder'] },
      { to: '/admin/tasks', label: 'Tasks', icon: 'i-lucide-list-todo', matchPrefix: '/admin/tasks' },
    ],
  },
  {
    // Records of what happened — split out of Workspace (Dec 2026).
    label: 'Logs',
    icon: 'i-lucide-scroll-text',
    roles: ['founder'],
    items: [
      { to: '/admin/activity', label: 'Activity', icon: 'i-lucide-history', matchPrefix: '/admin/activity' },
      // Every email ever sent, from our own log (Resend keeps only 30 days).
      { to: '/admin/emails', label: 'Emails', icon: 'i-lucide-mail', matchPrefix: '/admin/emails', roles: ['founder'] },
    ],
  },
  {
    // The other surfaces, each in a new tab (the admin session here stays
    // put). Moved out of the desktop header (Dec 2026) so the header stays
    // clean. Team signs in through the token exchange; Partners is a different
    // account type, so that one lands on its login.
    label: 'Pages',
    icon: 'i-lucide-square-arrow-out-up-right',
    noMobileTab: true,
    items: [
      { to: '/', label: 'Website', icon: 'i-lucide-globe', external: true },
      { to: '/team', label: 'Team workspace', icon: 'i-lucide-users-round', action: 'team' },
      { to: '/partners/login', label: 'Partner sign-in', icon: 'i-lucide-handshake', external: true },
    ],
  },
]

/** Leaves the admin (a new tab or an action): shown with a ↗, never "active". */
export function opensElsewhere(item: AdminNavItem): boolean {
  return !!item.external || !!item.action
}

export function isAdminNavActive(item: AdminNavItem, currentPath: string): boolean {
  if (opensElsewhere(item)) return false
  if (item.matchPrefix) return currentPath === item.matchPrefix || currentPath.startsWith(`${item.matchPrefix}/`)
  return currentPath === item.to
}

// Two-level role filter (group + item). A missing role (no RBAC yet) is
// permissive: every group/item shows, matching the current single-founder
// deployment. Once `/admin/me` returns a role, filtering becomes real with no
// further changes here. Groups left empty after filtering are dropped.
export function visibleAdminNav(role?: Role): NavGroup[] {
  const allows = (roles?: Role[]) => !roles || role == null || roles.includes(role)
  return adminNav
    .filter(group => allows(group.roles))
    .map(group => ({ ...group, items: group.items.filter(item => allows(item.roles)) }))
    .filter(group => group.items.length > 0)
}
