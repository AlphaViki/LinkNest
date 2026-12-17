<template>
  <template v-if="msg.file_url">
    <video :src="msg.file_url" controls preload="metadata" playsinline class="player" :aria-label="`Video ${msg.file_name ?? ''}`" />
    <p v-if="expiryWarning" class="expiry">{{ expiryWarning }}</p>
    <button type="button" class="dl" :disabled="downloading" @click="download">
      <AppIcon name="download" :size="16" /> {{ downloading ? 'Preparing…' : 'Download' }}
    </button>
  </template>
  <em v-else>Video expired</em>
</template>

<script setup>
import { useMediaDownload } from '../composables/useMediaDownload'
import AppIcon from './ui/AppIcon.vue'

const props = defineProps({ msg: { type: Object, required: true } })
const { downloading, expiryWarning, download } = useMediaDownload(() => props.msg)
</script>

<style scoped>
.player { display: block; width: 18rem; max-width: 100%; max-height: 20rem; aspect-ratio: 16 / 10; border-radius: var(--radius-md); background: #000; }
.expiry { padding: var(--sp-1) var(--sp-2) 0; font-size: var(--text-xs); }
.dl { display: inline-flex; align-items: center; gap: var(--sp-1); min-height: var(--tap); padding: 0 var(--sp-2); font-size: var(--text-sm); font-weight: 600; }
</style>
