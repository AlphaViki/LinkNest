import { ref, computed } from 'vue'
import api from '../utils/api'
import { useToastStore } from '../stores/toast'

/** Download action and expiry notice shared by the media bubbles and viewer. */
export function useMediaDownload(getMessage) {
  const toastStore  = useToastStore()
  const downloading = ref(false)

  const expiryWarning = computed(() => {
    const { media_expires_at: expires } = getMessage()
    if (!expires) return null
    const ms = new Date(expires) - Date.now()
    if (ms <= 0 || ms > 24 * 3600 * 1000) return null
    const h = Math.floor(ms / 3600000)
    const m = Math.floor((ms % 3600000) / 60000)
    return `Expires in ${h}h ${m}m. Save it now.`
  })

  async function download() {
    if (downloading.value) return
    downloading.value = true
    try {
      const res = await api.get(`/api/media/download/${getMessage().id}`)
      if (res.data.success) window.open(res.data.data.download_url, '_blank')
      else toastStore.error(res.data.message ?? 'Download failed.')
    } catch (err) {
      toastStore.error(err.response?.data?.message ?? 'Download failed. Please try again.')
    } finally {
      downloading.value = false
    }
  }

  return { downloading, expiryWarning, download }
}
