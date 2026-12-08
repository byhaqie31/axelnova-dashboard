// Which release is live, baked in by the deploy (docs/global/DEPLOY.md
// § Releases): "v1.4.0 · release 12", linking to that GitHub Release; "dev"
// locally (no link). Shown in the desktop profile menu and on the phone's
// More page (pages/admin/more.vue).
export function useAppRelease() {
  const { appVersion, appRelease } = useRuntimeConfig().public

  const releaseLabel = computed(() =>
    appRelease ? `${appVersion} · release ${appRelease}` : String(appVersion || 'dev'))

  const releaseUrl = computed(() => /^v\d+\.\d+\.\d+$/.test(String(appVersion))
    ? `https://github.com/byhaqie31/axelnova-dashboard/releases/tag/${appVersion}`
    : null)

  return { releaseLabel, releaseUrl }
}
