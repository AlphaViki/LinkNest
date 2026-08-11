<template>
  <div class="app-container">
    <OfflineBanner />
    <Toast />
    <InstallBanner v-if="installPromptEvent || isIosNotStandalone" :event="installPromptEvent" :is-ios="isIosNotStandalone" @dismiss="installPromptEvent = null" />

    <div v-if="authStore.isNavigating" class="splash-screen">
      <div class="splash-logo">{{ APP_NAME }}</div>
      <div class="spinner"></div>
    </div>
    <router-view v-else />
  </div>
</template>

<script setup>
import { ref, watch, onMounted, onUnmounted, computed } from 'vue'
import { useAuthStore }          from './stores/auth'
import { useUsersStore }         from './stores/users'
import { useNotificationsStore } from './stores/notifications'
import OfflineBanner from './components/OfflineBanner.vue'
import Toast         from './components/Toast.vue'
import InstallBanner from './components/InstallBanner.vue'
import api from './utils/api'
import { APP_NAME } from './utils/appName'

const authStore  = useAuthStore()
const usersStore = useUsersStore()
const notifStore = useNotificationsStore()

// ── PWA install prompt ─────────────────────────────────────────────────────

const installPromptEvent = ref(null)

const isIosNotStandalone = computed(() => {
  const isIos = /iphone|ipad|ipod/.test(navigator.userAgent.toLowerCase())
  const isStandalone = globalThis.matchMedia('(display-mode: standalone)').matches
  const hasVisited = !!localStorage.getItem('ln_has_visited')
  return isIos && !isStandalone && hasVisited
})

globalThis.addEventListener('beforeinstallprompt', e => {
  e.preventDefault()
  const hasVisited = !!localStorage.getItem('ln_has_visited')
  if (hasVisited) installPromptEvent.value = e
})

localStorage.setItem('ln_has_visited', '1')

// ── 60-second last_seen ping ───────────────────────────────────────────────

let pingInterval = null

function startPing() {
  if (pingInterval) return
  pingInterval = setInterval(() => {
    if (authStore.isAuthenticated) api.get('/api/auth/me').catch(() => {})
  }, 60_000)
}

function stopPing() {
  clearInterval(pingInterval)
  pingInterval = null
}

// ── Title badge ────────────────────────────────────────────────────────────

function updateTitle() {
  const count = notifStore.totalUnread
  document.title = count > 0 ? `(${count}) ${APP_NAME}` : APP_NAME
}

// ── Lifecycle ──────────────────────────────────────────────────────────────

onMounted(() => {
  if (authStore.isAuthenticated) {
    startPing()
    usersStore.initPresence()
  }
  watch(() => notifStore.totalUnread, updateTitle, { immediate: true })
})

onUnmounted(() => stopPing())

watch(() => authStore.isAuthenticated, authed => {
  if (authed) { startPing(); usersStore.initPresence() }
  else        { stopPing() }
})
</script>

<style>
* { box-sizing: border-box; margin: 0; padding: 0; }

body {
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
  background-color: #f3f4f6;
  color: #1f2937;
}

.app-container { min-height: 100vh; display: flex; flex-direction: column; }

.splash-screen {
  position: fixed; inset: 0; background: #0C447C;
  display: flex; flex-direction: column;
  align-items: center; justify-content: center;
  gap: 1.25rem; z-index: 9999;
}
.splash-logo { color: white; font-size: 2rem; font-weight: 700; letter-spacing: 0.05em; }
.spinner {
  width: 28px; height: 28px;
  border: 3px solid rgba(255,255,255,0.3);
  border-top-color: white; border-radius: 50%;
  animation: spin 0.75s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }

.btn {
  display: inline-flex; justify-content: center; align-items: center;
  padding: 0.5rem 1rem; background-color: #0C447C; color: white;
  border: none; border-radius: 0.375rem; font-weight: 500;
  cursor: pointer; transition: background-color 0.2s;
}
.btn:hover    { background-color: #0a3a6b; }
.btn:disabled { opacity: 0.7; cursor: not-allowed; }

.input {
  width: 100%; padding: 0.5rem 0.75rem;
  border: 1px solid #d1d5db; border-radius: 0.375rem;
  margin-bottom: 1rem; font-size: 1rem;
}
.input:focus { outline: none; border-color: #0C447C; box-shadow: 0 0 0 2px rgba(12,68,124,0.2); }

.card {
  background-color: white; padding: 2rem; border-radius: 0.5rem;
  box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06);
  max-width: 400px; width: 100%; margin: 2rem auto;
}
</style>
