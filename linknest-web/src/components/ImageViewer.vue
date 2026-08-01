<template>
  <teleport to="body">
    <div class="viewer-overlay" @click.self="close" @keydown.esc="close" tabindex="-1" ref="overlay">
      <button class="viewer-close" @click="close">✕</button>
      <img :src="src" class="viewer-img" alt="Full-size image" @click.stop />
      <div class="viewer-actions">
        <button class="dl-btn" :disabled="downloading" @click="download">
          {{ downloading ? 'Preparing…' : '⬇ Download' }}
        </button>
      </div>
    </div>
  </teleport>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import api from '../utils/api'

const props = defineProps({
  src:       { type: String, required: true },
  messageId: { type: Number, required: true },
})
const emit = defineEmits(['close'])

const overlay     = ref(null)
const downloading = ref(false)

onMounted(() => overlay.value?.focus())

function close() { emit('close') }

async function download() {
  downloading.value = true
  try {
    const res = await api.get(`/api/media/download/${props.messageId}`)
    if (res.data.success) window.open(res.data.data.download_url, '_blank')
  } finally {
    downloading.value = false
  }
}
</script>

<style scoped>
.viewer-overlay {
  position: fixed; inset: 0; z-index: 200;
  background: rgba(0,0,0,0.9);
  display: flex; flex-direction: column;
  align-items: center; justify-content: center;
  gap: 1rem; outline: none;
}
.viewer-close {
  position: absolute; top: 1rem; right: 1rem;
  background: rgba(255,255,255,0.15); border: none; border-radius: 50%;
  color: white; font-size: 1.125rem; width: 2.5rem; height: 2.5rem;
  cursor: pointer; display: flex; align-items: center; justify-content: center;
}
.viewer-close:hover { background: rgba(255,255,255,0.25); }
.viewer-img {
  max-width: min(90vw, 900px); max-height: 80vh;
  object-fit: contain; border-radius: 0.5rem;
}
.viewer-actions { display: flex; gap: 1rem; }
.dl-btn {
  background: white; color: #111827; border: none;
  border-radius: 0.5rem; padding: 0.5rem 1.25rem;
  font-size: 0.9375rem; cursor: pointer; font-weight: 500;
}
.dl-btn:hover:not(:disabled) { background: #f3f4f6; }
.dl-btn:disabled { opacity: 0.6; cursor: not-allowed; }
</style>
