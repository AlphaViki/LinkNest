<template>
  <template v-if="msg.file_url">
    <button type="button" class="thumb" :aria-label="`Open photo ${msg.file_name ?? ''}`" @click="viewerOpen = true">
      <img :src="msg.file_url" alt="" loading="lazy" />
    </button>
    <p v-if="expiryWarning" class="expiry">{{ expiryWarning }}</p>
    <ImageViewer v-if="viewerOpen" :msg="msg" @close="viewerOpen = false" />
  </template>
  <em v-else>Photo expired</em>
</template>

<script setup>
import { ref } from 'vue'
import ImageViewer from './ImageViewer.vue'
import { useMediaDownload } from '../composables/useMediaDownload'

const props = defineProps({ msg: { type: Object, required: true } })
const viewerOpen = ref(false)
const { expiryWarning } = useMediaDownload(() => props.msg)
</script>

<style scoped>
.thumb { display: block; border-radius: var(--radius-md); overflow: hidden; background: var(--border); }
.thumb img { display: block; min-width: 8rem; min-height: 6rem; max-width: min(18rem, 100%); max-height: 20rem; object-fit: cover; }
.expiry { padding: var(--sp-1) var(--sp-2) 0; font-size: var(--text-xs); }
</style>
