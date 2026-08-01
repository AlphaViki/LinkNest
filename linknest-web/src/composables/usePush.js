import { useNotificationsStore } from '../stores/notifications'

export function usePush() {
  const notifStore = useNotificationsStore()

  const DISMISS_KEY     = 'ln_push_dismissed_until'
  const isDismissed     = () => Date.now() < parseInt(localStorage.getItem(DISMISS_KEY) || '0')
  const shouldShowPrompt = () =>
    'Notification' in window &&
    notifStore.permissionState === 'default' &&
    !isDismissed()

  function dismissFor7Days() {
    localStorage.setItem(DISMISS_KEY, String(Date.now() + 7 * 24 * 60 * 60 * 1000))
  }

  async function enable() {
    await notifStore.requestPermission()
  }

  async function disable() {
    await notifStore.unsubscribe()
  }

  return {
    shouldShowPrompt,
    dismissFor7Days,
    enable,
    disable,
    permissionState: notifStore.permissionState,
  }
}
