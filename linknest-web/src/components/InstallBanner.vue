<template>
  <Transition name="sheet">
    <div v-if="visible" class="install-banner">
      <!-- iOS instructions -->
      <template v-if="isIos">
        <div class="install-text">
          <strong>Add {{ APP_NAME }} to your home screen</strong>
          <span>Tap the Share button <span class="ios-icon">⎙</span>, then "Add to Home Screen".</span>
        </div>
        <button class="install-btn ghost" @click="dismiss">Got it</button>
      </template>

      <!-- Android / desktop native prompt -->
      <template v-else>
        <div class="install-text">
          <strong>Install {{ APP_NAME }}</strong>
          <span>Add it to your home screen for faster access.</span>
        </div>
        <div class="install-actions">
          <button class="install-btn" @click="install">Install</button>
          <button class="install-btn ghost" @click="dismiss">Not now</button>
        </div>
      </template>
    </div>
  </Transition>
</template>

<script setup>
import { ref, onMounted } from 'vue'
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
.install-banner {
  position: fixed; left: 50%; transform: translateX(-50%);
  bottom: 1rem; z-index: 550;
  width: min(92vw, 440px);
  background: white; border: 1px solid #e5e7eb;
  border-radius: 0.75rem; box-shadow: 0 8px 24px rgba(0,0,0,0.18);
  padding: 1rem 1.125rem;
  display: flex; align-items: center; gap: 1rem;
}
.install-text { flex: 1; display: flex; flex-direction: column; gap: 0.125rem; min-width: 0; }
.install-text strong { font-size: 0.9375rem; color: #111827; }
.install-text span   { font-size: 0.8125rem; color: #6b7280; }
.ios-icon { font-weight: 700; }

.install-actions { display: flex; gap: 0.5rem; flex-shrink: 0; }
.install-btn {
  padding: 0.5rem 1rem; border: none; border-radius: 0.5rem;
  background: #0C447C; color: white; font-size: 0.875rem;
  font-weight: 500; cursor: pointer; white-space: nowrap;
}
.install-btn:hover { background: #0a3a6b; }
.install-btn.ghost { background: transparent; color: #6b7280; }
.install-btn.ghost:hover { background: #f3f4f6; }

.sheet-enter-active, .sheet-leave-active { transition: transform 0.3s ease, opacity 0.3s ease; }
.sheet-enter-from, .sheet-leave-to       { transform: translate(-50%, 120%); opacity: 0; }
</style>
