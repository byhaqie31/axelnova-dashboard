// Installing the admin as an app (Settings › Install the admin). The admin has
// its own manifest (public/favicon/admin.webmanifest, linked by
// layouts/admin.vue) that starts at /admin. Chrome, Edge and Android fire
// `beforeinstallprompt` when it can be installed: plugins/install-prompt.client.ts
// keeps that event here so Settings can offer a real Install button. Safari
// never fires it, so an iPhone gets the Share › Add to Home Screen steps.
// Module-level state is written only in the browser (the plugin is client-only).

interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

const deferredPrompt = shallowRef<BeforeInstallPromptEvent | null>(null)
const installed = ref(false)

export function captureInstallPrompt(event: Event): void {
  event.preventDefault() // no mini-infobar; Settings offers the install instead
  deferredPrompt.value = event as BeforeInstallPromptEvent
}

export function markAppInstalled(): void {
  deferredPrompt.value = null
  installed.value = true
}

export function useInstallApp() {
  // Known only in the browser — callers render these states client-side.
  const standalone = ref(false)
  const ios = ref(false)

  onMounted(() => {
    standalone.value = window.matchMedia('(display-mode: standalone)').matches
      || (navigator as Navigator & { standalone?: boolean }).standalone === true
    // iPadOS reports itself as a Mac; touch points give it away.
    ios.value = /iphone|ipad|ipod/i.test(navigator.userAgent)
      || (/macintosh/i.test(navigator.userAgent) && navigator.maxTouchPoints > 1)
  })

  const canPrompt = computed(() => deferredPrompt.value !== null)

  async function install(): Promise<void> {
    const event = deferredPrompt.value
    if (!event) return
    deferredPrompt.value = null // the browser lets a prompt be shown only once
    await event.prompt()
    const { outcome } = await event.userChoice
    if (outcome === 'accepted') installed.value = true
  }

  return { standalone, ios, canPrompt, installed: readonly(installed), install }
}
