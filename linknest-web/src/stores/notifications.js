import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import api from '../utils/api'

export const useNotificationsStore = defineStore('notifications', () => {
  const pushSubscription = ref(null)
  const permissionState  = ref(Notification?.permission ?? 'default')
  const unreadCounts     = ref({}) // { [convId]: number }

  const totalUnread = computed(() =>
    Object.values(unreadCounts.value).reduce((sum, n) => sum + n, 0)
  )

  function incrementUnread(convId) {
    unreadCounts.value[convId] = (unreadCounts.value[convId] ?? 0) + 1
  }

  function clearUnread(convId) {
    unreadCounts.value[convId] = 0
  }

  async function requestPermission() {
    if (!('Notification' in window)) return 'denied'
    const result = await Notification.requestPermission()
    permissionState.value = result
    if (result === 'granted') await subscribeToVapid()
    return result
  }

  async function subscribeToVapid() {
    try {
      const reg = await navigator.serviceWorker.ready
      const sub = await reg.pushManager.subscribe({
        userVisibleOnly:      true,
        applicationServerKey: urlBase64ToUint8Array(import.meta.env.VITE_VAPID_PUBLIC_KEY),
      })
      pushSubscription.value = sub
      const json = sub.toJSON()
      await api.post('/api/push/subscribe', {
        endpoint:   json.endpoint,
        public_key: json.keys?.p256dh,
        auth_token: json.keys?.auth,
      })
    } catch (err) {
      console.error('Push subscription failed:', err)
    }
  }

  async function unsubscribe() {
    if (!pushSubscription.value) return
    try {
      await api.delete('/api/push/unsubscribe', {
        data: { endpoint: pushSubscription.value.endpoint },
      })
      await pushSubscription.value.unsubscribe()
      pushSubscription.value = null
      permissionState.value  = 'default'
    } catch (err) {
      console.error('Unsubscribe failed:', err)
    }
  }

  // Convert VAPID public key from base64url to Uint8Array
  function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4)
    const base64  = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/')
    const raw     = atob(base64)
    return Uint8Array.from([...raw].map(c => c.charCodeAt(0)))
  }

  return {
    pushSubscription,
    permissionState,
    unreadCounts,
    totalUnread,
    incrementUnread,
    clearUnread,
    requestPermission,
    subscribeToVapid,
    unsubscribe,
  }
})
