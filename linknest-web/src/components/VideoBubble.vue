<template>
  <div class="video-bubble">
    <template v-if="msg.file_url">
      <video
        :src="msg.file_url"
        controls
        preload="metadata"
        class="video-player"
      />
      <div v-if="expiryWarning" class="expiry-warn">{{ expiryWarning }} — save now</div>
      <button class="dl-btn" :disabled="downloading" @click="download">
        {{ downloading ? 'Preparing…' : '⬇ Download' }}
      </button>
    </template>
    <div v-else class="tombstone">🎬 Video expired</div>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import api from '../utils/api'

const props = defineProps({ msg: { type: Object, required: true } })
const downloading = ref(false)

const expiryWarning = computed(() => {
  if (!props.msg.media_expires_at) return null
  const ms = new Date(props.msg.media_expires_at) - Date.now()
  if (ms <= 0 || ms > 24 * 3600 * 1000) return null
  const h = Math.floor(ms / 3600000)
  const m = Math.floor((ms % 3600000) / 60000)
  return `Expires in ${h}h ${m}m`
})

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
.video-bubble { display: flex; flex-direction: column; gap: 0.25rem; }
.video-player {
  max-width: 280px; border-radius: 0.5rem;
  display: block; background: #000;
}
.expiry-warn { font-size: 0.6875rem; color: #f59e0b; }
.dl-btn {
  background: rgba(0,0,0,0.4); color: white; border: none;
  border-radius: 0.375rem; padding: 0.2rem 0.5rem;
  font-size: 0.75rem; cursor: pointer; align-self: flex-start;
}
.dl-btn:hover:not(:disabled) { background: rgba(0,0,0,0.55); }
.dl-btn:disabled { opacity: 0.6; cursor: not-allowed; }
.tombstone { font-size: 0.875rem; color: #9ca3af; font-style: italic; }
</style>
