<template>
  <Teleport to="body">
    <div ref="overlay" class="viewer" role="dialog" aria-modal="true" :aria-label="title" tabindex="-1" @click.self="$emit('close')">
      <div class="bar">
        <button type="button" class="viewer-btn" aria-label="Close photo" @click="$emit('close')"><AppIcon name="close" :size="22" /></button>
        <button v-if="msg" type="button" class="viewer-btn" aria-label="Download photo" :disabled="downloading" @click="download">
          <span v-if="downloading" class="spinner" aria-hidden="true" /><AppIcon v-else name="download" :size="22" />
        </button>
      </div>
      <img :src="msg?.file_url ?? src" :alt="msg?.file_name ?? title" />
    </div>
  </Teleport>
</template>

<script setup>
import { ref } from 'vue'
import { useFocusTrap } from '../composables/useFocusTrap'
import { useMediaDownload } from '../composables/useMediaDownload'
import AppIcon from './ui/AppIcon.vue'

// Either a chat message (which can be downloaded) or a plain picture address
const props = defineProps({
  msg:   { type: Object, default: null },
  src:   { type: String, default: '' },
  title: { type: String, default: 'Photo' },
})
const emit = defineEmits(['close'])

const overlay = ref(null)
const { downloading, download } = useMediaDownload(() => props.msg)
useFocusTrap(overlay, () => emit('close'))
</script>

<style scoped>
.viewer {
  position: fixed; inset: 0; z-index: var(--z-modal); outline: none;
  display: flex; flex-direction: column; align-items: center;
  padding: var(--safe-top) var(--safe-right) var(--safe-bottom) var(--safe-left);
  background: rgb(10 14 18 / 0.94);
}
.bar { display: flex; justify-content: space-between; width: 100%; padding: var(--sp-3); flex-shrink: 0; }
.viewer-btn { display: grid; place-items: center; width: 2.75rem; height: 2.75rem; border-radius: 50%; background: rgb(255 255 255 / 0.15); color: #fff; }
.viewer-btn:hover { background: rgb(255 255 255 / 0.28); }
.viewer-btn:focus-visible { outline-color: #fff; }
.viewer img { margin: auto; min-height: 0; max-width: calc(100% - 1.5rem); max-height: calc(100% - 5.5rem); object-fit: contain; }
</style>
