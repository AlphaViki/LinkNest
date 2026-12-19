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
      const msg = getMessage()
      const res = await api.get(`/api/media/download/${msg.id}`)
      if (res.data.success) await saveAs(res.data.data.download_url, msg.file_name)
      else toastStore.error(res.data.message ?? 'Download failed.')
    } catch (err) {
      toastStore.error(err.response?.data?.message ?? 'Download failed. Please try again.')
    } finally {
      downloading.value = false
    }
  }

  return { downloading, expiryWarning, download }
}

/**
 * Save under the file's real name. Stored files have generated names, and a
 * signed link on the local disk can't set Content-Disposition, so the browser
 * would otherwise save "5f3a….pdf". Falls back to opening the link (e.g. if
 * the files live on another origin without CORS).
 */
async function saveAs(url, name) {
  try {
    const res = await fetch(url)
    if (!res.ok) throw new Error(String(res.status))
    const href = URL.createObjectURL(await res.blob())
    const a = Object.assign(document.createElement('a'), { href, download: name || '' })
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(href), 10_000)
  } catch {
    window.open(url, '_blank')
  }
}
