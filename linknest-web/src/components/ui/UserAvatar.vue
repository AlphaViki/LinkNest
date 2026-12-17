<template>
  <component
    :is="canZoom ? 'button' : 'span'" class="avatar" :class="[size, { zoom: canZoom }]"
    :type="canZoom ? 'button' : undefined" :aria-label="canZoom ? `View photo of ${name}` : undefined"
    v-on="canZoom ? { click: () => { viewerOpen = true } } : {}"
  >
    <img v-if="showImage" :src="src" alt="" @error="failedSrc = src" />
    <span v-else aria-hidden="true">{{ initials(name) }}</span>
    <span v-if="online" class="dot"><span class="sr-only">Online</span></span>
    <ImageViewer v-if="viewerOpen && canZoom" :src="src" :title="`Photo of ${name}`" @close="viewerOpen = false" />
  </component>
</template>

<script setup>
import { ref, computed } from 'vue'
import { initials } from '../../utils/format'
import ImageViewer from '../ImageViewer.vue'

const props = defineProps({
  name:   { type: String, default: '' },
  src:    { type: String, default: null },
  size:   { type: String, default: 'md' }, // sm | md | lg | xl
  online: { type: Boolean, default: false },
  zoomable: { type: Boolean, default: false }, // tap a real photo to see it full size
})

// The API falls back to generated ui-avatars images; our own initials look the
// same everywhere and work offline. Any image that fails also falls back.
const failedSrc = ref(null)
const showImage = computed(() =>
  !!props.src && props.src !== failedSrc.value && !props.src.includes('ui-avatars.com')
)

const canZoom    = computed(() => props.zoomable && showImage.value)
const viewerOpen = ref(false)
</script>

<style scoped>
.avatar {
  position: relative; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
  width: var(--d); height: var(--d); border-radius: 50%;
  background: var(--brand-soft-strong); color: var(--brand);
  font-size: calc(var(--d) * 0.34); font-weight: 700; line-height: 1; user-select: none;
}
.sm { --d: 2.25rem; }
.md { --d: 2.5rem; }
.lg { --d: 3rem; }
.xl { --d: 5.5rem; }
img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
.zoom { cursor: zoom-in; }
.dot {
  position: absolute; right: 0; bottom: 0; width: 28%; height: 28%;
  background: var(--online); border: 2px solid var(--surface); border-radius: 50%;
}
</style>
