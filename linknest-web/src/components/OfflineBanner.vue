<template>
  <Transition name="banner">
    <div v-if="show" class="offline-banner" role="alert">
      <span class="dot" />
      {{ message }}
    </div>
  </Transition>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useChatStore } from '../stores/chat'

const chatStore = useChatStore()
const show    = ref(false)
const message = ref("You're offline — messages will send when reconnected.")

function update() {
  show.value    = !navigator.onLine || chatStore.isOffline
  message.value = !navigator.onLine
    ? "You're offline — messages will send when reconnected."
    : "Reconnecting…"
}

onMounted(() => {
  window.addEventListener('online',  update)
  window.addEventListener('offline', update)
  update()
})

onUnmounted(() => {
  window.removeEventListener('online',  update)
  window.removeEventListener('offline', update)
})
</script>

<style scoped>
.offline-banner {
  position: fixed; top: 0; left: 0; right: 0; z-index: 500;
  background: #1f2937; color: white;
  display: flex; align-items: center; justify-content: center;
  gap: 0.5rem; padding: 0.5rem 1rem;
  font-size: 0.875rem; font-weight: 500;
}
.dot {
  width: 0.5rem; height: 0.5rem; border-radius: 50%;
  background: #f59e0b; flex-shrink: 0;
  animation: pulse 1.5s ease-in-out infinite;
}
.banner-enter-active, .banner-leave-active { transition: transform 0.25s ease, opacity 0.25s ease; }
.banner-enter-from, .banner-leave-to       { transform: translateY(-100%); opacity: 0; }

@keyframes pulse {
  0%, 100% { opacity: 1; }
  50%       { opacity: 0.4; }
}
</style>
