<template>
  <div class="file-bubble">
    <template v-if="msg.file_url || msg.file_name">
      <div class="file-card">
        <span class="file-icon">{{ fileIcon }}</span>
        <div class="file-info">
          <span class="file-name">{{ msg.file_name ?? 'File' }}</span>
          <span class="file-size">{{ formatSize(msg.file_size) }}</span>
        </div>
        <button
          v-if="msg.file_url"
          class="dl-btn"
          :disabled="downloading"
          @click="download"
          title="Download"
        >{{ downloading ? '…' : '⬇' }}</button>
        <span v-else class="expired-tag">Expired</span>
      </div>
      <div v-if="expiryWarning" class="expiry-warn">{{ expiryWarning }} — save now</div>
    </template>
    <div v-else class="tombstone">📎 File expired</div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import api from '../utils/api'

const props = defineProps({ msg: { type: Object, required: true } })
const downloading = ref(false)

const fileIcon = computed(() => {
  const mime = props.msg.file_mime ?? ''
  if (mime === 'application/pdf') return '📄'
  if (mime.includes('word') || mime.includes('msword')) return '📝'
  if (mime.includes('excel') || mime.includes('spreadsheet')) return '📊'
  if (mime.includes('powerpoint') || mime.includes('presentation')) return '📑'
  if (mime === 'application/zip' || mime.includes('rar')) return '🗜'
  if (mime.startsWith('text/')) return '📃'
  return '📎'
})

const expiryWarning = computed(() => {
  if (!props.msg.media_expires_at) return null
  const ms = new Date(props.msg.media_expires_at) - Date.now()
  if (ms <= 0 || ms > 24 * 3600 * 1000) return null
  const h = Math.floor(ms / 3600000)
  const m = Math.floor((ms % 3600000) / 60000)
  return `Expires in ${h}h ${m}m`
})

function formatSize(bytes) {
  if (!bytes) return ''
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

async function download() {
  downloading.value = true
  try {
    const res = await api.get(`/api/media/download/${props.msg.id}`)
    if (res.data.success) window.open(res.data.data.download_url, '_blank')
  } finally {
    downloading.value = false
  }
}
</script>

<style scoped>
.file-bubble  { display: flex; flex-direction: column; gap: 0.25rem; }
.file-card    {
  display: flex; align-items: center; gap: 0.5rem;
  background: rgba(255,255,255,0.12); border-radius: 0.5rem;
  padding: 0.5rem 0.625rem; min-width: 180px; max-width: 240px;
}
.bubble-theirs .file-card { background: #f3f4f6; }
.file-icon  { font-size: 1.75rem; flex-shrink: 0; }
.file-info  { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.file-name  {
  font-size: 0.8125rem; font-weight: 600;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.file-size  { font-size: 0.6875rem; opacity: 0.7; }
.dl-btn {
  background: rgba(255,255,255,0.2); border: none;
  border-radius: 0.375rem; padding: 0.25rem 0.5rem;
  font-size: 1rem; cursor: pointer; flex-shrink: 0;
}
.dl-btn:hover:not(:disabled) { background: rgba(255,255,255,0.35); }
.dl-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.expired-tag { font-size: 0.6875rem; color: #9ca3af; flex-shrink: 0; }
.expiry-warn { font-size: 0.6875rem; color: #f59e0b; }
.tombstone   { font-size: 0.875rem; color: #9ca3af; font-style: italic; }
</style>
