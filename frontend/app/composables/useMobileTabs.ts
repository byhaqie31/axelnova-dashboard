import type { ComputedRef, Ref } from 'vue'
import type { NavGroup } from '~/data/adminNav'
import { resolveMobileTabs } from '~/utils/mobileTabs'

// The phone bottom bar's module picks (Settings › Phone bottom bar), saved on
// this device in a cookie like the other admin prefs, so SSR renders the
// chosen bar with no flash. The value lives in shared state as well, so a pick
// made on the Settings page shows in the bar at once. null = the defaults.
const COOKIE = 'axn_admin_mobile_tabs'

export function useMobileTabs(groups: Ref<NavGroup[]> | ComputedRef<NavGroup[]>) {
  const cookie = usePrefCookie<string[] | null>(COOKIE, () => null)
  const picked = useState<string[] | null>(COOKIE, () => cookie.value ?? null)

  const tabs = computed(() => resolveMobileTabs(groups.value, picked.value))

  function save(labels: string[] | null): void {
    picked.value = labels
    cookie.value = labels
  }

  return { tabs, save }
}
