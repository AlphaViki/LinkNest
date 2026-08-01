<template>
  <div class="image-bubble">
    <template v-if="msg.file_url">
      <img
        :src="msg.file_url"
        class="thumb"
        alt="Image"
        loading="lazy"
        @click="viewerOpen = true"
      />
      <div v-if="expiryWarning" class="expiry-warn">{{ expiryWarning }} — save now</div>
      <button class="dl-btn small" @click="download">⬇ Download</button>
    </template>
    <div v-else class="tombstone">🖼 Image expired</div>

    <ImageViewer
      v-if="viewerOpen"
      :src="msg.file_url"
      :message-id="msg.id"
      @close="viewerOpen = false"
    />
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import ImageViewer from './ImageViewer.vue'
import api from '../utils/api'

const props = defineProps({ msg: { type: Object, required: true } })
const viewerOpen  = ref(false)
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
.image-bubble { display: flex; flex-direction: column; gap: 0.25rem; }
.thumb {
  max-width: 200px; border-radius: 0.5rem; cursor: pointer;
  display: block; object-fit: cover;
}
.thumb:hover { opacity: 0.9; }
.expiry-warn { font-size: 0.6875rem; color: #f59e0b; }
.dl-btn {
  background: rgba(0,0,0,0.4); color: white; border: none;
  border-radius: 0.375rem; padding: 0.2rem 0.5rem;
  font-size: 0.75rem; cursor: pointer; align-self: flex-start;
}
.dl-btn:hover { background: rgba(0,0,0,0.55); }
.tombstone { font-size: 0.875rem; color: #9ca3af; font-style: italic; }
</style>
