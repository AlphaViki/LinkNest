<template>
  <div v-if="msg.file_url || msg.file_name" class="file">
    <span class="icon" :class="{ mine }"><AppIcon name="file" :size="22" /></span>
    <div class="info">
      <div class="name">{{ msg.file_name ?? 'File' }}</div>
      <div class="sub">{{ [extension, formatSize(msg.file_size), msg.file_url ? '' : 'Expired'].filter(Boolean).join(' · ') }}</div>
      <div v-if="expiryWarning && msg.file_url" class="sub">{{ expiryWarning }}</div>
    </div>
    <button v-if="msg.file_url" type="button" class="icon-btn dl" :class="{ mine }" :disabled="downloading" :aria-label="`Download ${msg.file_name ?? 'file'}`" @click="download">
      <span v-if="downloading" class="spinner" aria-hidden="true" /><AppIcon v-else name="download" />
    </button>
  </div>
  <em v-else>File expired</em>
</template>

<script setup>
import { computed } from 'vue'
import { useMediaDownload } from '../composables/useMediaDownload'
import { formatSize } from '../utils/format'
import AppIcon from './ui/AppIcon.vue'

const props = defineProps({
  msg:  { type: Object, required: true },
  mine: { type: Boolean, default: false },
})
const { downloading, expiryWarning, download } = useMediaDownload(() => props.msg)
const extension = computed(() => props.msg.file_name?.match(/\.(\w{1,5})$/)?.[1].toUpperCase() ?? '')
</script>

<style scoped>
.file { display: flex; align-items: center; gap: var(--sp-3); width: 17rem; max-width: 100%; }
.icon { display: grid; place-items: center; flex-shrink: 0; width: 2.5rem; height: 2.5rem; border-radius: var(--radius-sm); background: var(--brand-soft); color: var(--brand); }
.icon.mine { background: rgb(255 255 255 / 0.14); color: inherit; }
.info { flex: 1; min-width: 0; }
.name { font-weight: 600; font-size: var(--text-sm); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.sub { font-size: var(--text-xs); }
.dl.mine { color: inherit; }
.dl.mine:hover:not(:disabled) { background: rgb(255 255 255 / 0.18); color: inherit; }
</style>
