<template>
  <div class="app">
    <OfflineBanner />

    <div v-if="!ready" class="splash" role="status">
      <img src="/icons/icon-192.png" alt="" width="72" height="72" />
      <span class="splash-name">{{ APP_NAME }}</span>
      <span class="spinner" aria-hidden="true" />
      <span class="sr-only">Loading</span>
    </div>
    <EmptyState v-else-if="authStore.unreachable && !authStore.user" icon="alert" title="Can't connect" text="Check your connection. You're still logged in.">
      <button type="button" class="btn" @click="reload">Try again</button>
    </EmptyState>
    <router-view v-else />

    <InstallBanner v-if="installPromptEvent || isIosNotStandalone" :event="installPromptEvent" :is-ios="isIosNotStandalone" @dismiss="installPromptEvent = null" />
    <AppToast />
    <ConfirmDialog />
  </div>
</template>

<script setup>
import { ref, watch, onMounted, onUnmounted, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore }     from './stores/auth'
import { useAdminStore }    from './stores/admin'
import { useChatStore }     from './stores/chat'
import { useRequestsStore } from './stores/requests'
import { useUsersStore }    from './stores/users'
import { useViewportHeight } from './composables/useViewportHeight'
import OfflineBanner from './components/OfflineBanner.vue'
import AppToast      from './components/AppToast.vue'
import InstallBanner from './components/InstallBanner.vue'
import ConfirmDialog from './components/ui/ConfirmDialog.vue'
import EmptyState    from './components/ui/EmptyState.vue'
import api from './utils/api'
import { APP_NAME } from './utils/appName'

const authStore     = useAuthStore()
const adminStore    = useAdminStore()
const chatStore     = useChatStore()
const requestsStore = useRequestsStore()
const usersStore    = useUsersStore()

useViewportHeight()

// Splash only while the first route (and the session check) resolves. Later
// navigations keep the current page mounted.
const ready = ref(false)
useRouter().isReady().catch(() => {}).finally(() => { ready.value = true })

function reload() { globalThis.location.reload() }
globalThis.addEventListener('online', () => { if (authStore.unreachable && !authStore.user) reload() })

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

watch(() => chatStore.unreadTotal, count => {
  document.title = count > 0 ? `(${count}) ${APP_NAME}` : APP_NAME
}, { immediate: true })

// ── Lifecycle ──────────────────────────────────────────────────────────────

onMounted(() => {
  if (authStore.isAuthenticated) {
    startPing()
    usersStore.initPresence()
  }
})

onUnmounted(() => stopPing())

watch(() => authStore.isAuthenticated, authed => {
  if (authed) { startPing(); usersStore.initPresence(); return }
  // Signed out: the next person on this device must not see this one's chats
  stopPing()
  chatStore.reset()
  requestsStore.reset()
  usersStore.reset()
  adminStore.reset()
  globalThis.Echo?.leaveAllChannels()
})
</script>

<style scoped>
/* The brand-coloured top inset keeps the white iOS status bar text readable
   when installed; pages below never need to know about it. */
.app {
  position: fixed; inset: 0 0 auto; height: var(--app-height);
  display: flex; flex-direction: column; overflow: hidden;
  padding: var(--safe-top) var(--safe-right) 0 var(--safe-left);
  background: linear-gradient(var(--brand) var(--safe-top), var(--bg) 0);
}
.splash {
  position: fixed; inset: 0; z-index: var(--z-splash);
  display: flex; flex-direction: column; align-items: center; justify-content: center; gap: var(--sp-4);
  background: var(--brand); color: var(--on-brand);
}
.splash-name { font-size: var(--text-xl); font-weight: 700; }
</style>
