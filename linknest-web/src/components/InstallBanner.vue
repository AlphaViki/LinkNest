<template>
  <Transition name="sheet">
    <aside v-if="visible" class="install-banner" aria-label="Install app">
      <!-- iOS instructions -->
      <template v-if="isIos">
        <div class="install-text">
          <strong>Add {{ APP_NAME }} to your home screen</strong>
          <span>Tap Share <AppIcon name="share" :size="16" class="ios-icon" />, then "Add to Home Screen".</span>
        </div>
        <button type="button" class="btn btn-secondary" @click="dismiss">Got it</button>
      </template>

      <!-- Android / desktop native prompt -->
      <template v-else>
        <div class="install-text">
          <strong>Install {{ APP_NAME }}</strong>
          <span>Open it like any other app, with notifications.</span>
        </div>
        <div class="install-actions">
          <button type="button" class="btn" @click="install">Install</button>
          <button type="button" class="btn btn-ghost" @click="dismiss">Not now</button>
        </div>
      </template>
    </aside>
  </Transition>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import AppIcon from './ui/AppIcon.vue'
import { APP_NAME } from '../utils/appName'

const props = defineProps({
  event: { type: Object, default: null },
  isIos: { type: Boolean, default: false },
})
const emit = defineEmits(['dismiss'])

const DISMISS_KEY = 'ln_install_dismissed_until'
const visible = ref(false)

onMounted(() => {
  const until = Number.parseInt(localStorage.getItem(DISMISS_KEY) || '0')
  if (Date.now() >= until) visible.value = true
})

async function install() {
  if (!props.event) { dismiss(); return }
  props.event.prompt()
  try {
    await props.event.userChoice
  } finally {
    visible.value = false
    emit('dismiss')
  }
}

function dismiss() {
  localStorage.setItem(DISMISS_KEY, String(Date.now() + 7 * 24 * 60 * 60 * 1000))
  visible.value = false
  emit('dismiss')
}
</script>

<style scoped>
/* In the page flow at the top on phones, so it never covers the navigation or
   composer; a floating card where there is room. */
.install-banner {
  order: -1; flex-shrink: 0;
  display: flex; flex-wrap: wrap; align-items: center; gap: var(--sp-3);
  padding: var(--sp-3) var(--sp-4);
  background: var(--brand-soft); border-bottom: 1px solid var(--border);
}
.install-text { flex: 1 1 14rem; display: flex; flex-direction: column; }
.install-text span { font-size: var(--text-sm); color: var(--text-muted); }
.ios-icon { display: inline; vertical-align: -0.2em; }
.install-actions { display: flex; gap: var(--sp-2); }

@media (min-width: 768px) {
  .install-banner {
    position: fixed; right: var(--sp-6); bottom: 6rem; z-index: var(--z-install);
    width: 26rem; padding: var(--sp-4);
    background: var(--surface); border: 1px solid var(--border);
    border-radius: var(--radius-md); box-shadow: var(--shadow-lg);
  }
}
.sheet-enter-active, .sheet-leave-active { transition: opacity 0.2s; }
.sheet-enter-from, .sheet-leave-to { opacity: 0; }
</style>
