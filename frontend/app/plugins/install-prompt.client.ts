// Keeps the browser's "install this app" offer for the admin so Settings can
// show a real Install button (composables/useInstallApp.ts). Only on /admin
// pages: the public site keeps the browser's own behaviour.
import { captureInstallPrompt, markAppInstalled } from '~/composables/useInstallApp'

export default defineNuxtPlugin(() => {
  window.addEventListener('beforeinstallprompt', (event) => {
    if (window.location.pathname.startsWith('/admin')) captureInstallPrompt(event)
  })
  window.addEventListener('appinstalled', markAppInstalled)
})
