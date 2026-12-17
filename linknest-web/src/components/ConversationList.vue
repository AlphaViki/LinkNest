<template>
  <section class="sidebar" aria-label="Conversations">
    <header class="sidebar-header">
      <RouterLink to="/profile" class="profile-link" aria-label="Your profile">
        <UserAvatar :name="authStore.user?.name" :src="authStore.user?.avatar_url" size="sm" />
      </RouterLink>
      <h1 class="sidebar-title">{{ isRequestsView ? 'Requests' : 'Chats' }}</h1>
      <RouterLink v-if="authStore.user?.role === 'admin'" to="/admin" class="btn btn-ghost admin-link">
        <AppIcon name="shield" :size="18" /> Admin
      </RouterLink>
      <button type="button" class="icon-btn" aria-label="New conversation" title="New conversation" @click="showStartModal = true">
        <AppIcon name="plus" :size="22" />
      </button>
    </header>

    <div v-show="!isRequestsView" class="tools">
      <div class="search">
        <AppIcon name="search" :size="18" />
        <input v-model="search" type="search" class="input" placeholder="Search chats" aria-label="Search chats" />
      </div>
      <div class="filters" role="group" aria-label="Filter chats">
        <button type="button" class="chip" :aria-pressed="!unreadOnly" @click="unreadOnly = false">All</button>
        <button type="button" class="chip" :aria-pressed="unreadOnly" @click="unreadOnly = true">
          Unread<template v-if="unreadChats"> ({{ unreadChats }})</template>
        </button>
      </div>
    </div>

    <!-- Scroll body with pull-to-refresh -->
    <div ref="scrollBodyRef" class="scroll-body" @touchstart.passive="onTouchStart" @touchmove.passive="onTouchMove" @touchend="onTouchEnd">
      <div v-if="refreshing" class="refreshing" role="status"><span class="spinner" aria-hidden="true" /><span class="sr-only">Refreshing</span></div>

      <div v-if="loadError" class="notice notice-error load-error">
        Couldn't load your chats.
        <button type="button" class="btn btn-secondary" @click="load">Try again</button>
      </div>

      <!-- Section A: Incoming requests -->
      <div v-if="requestsStore.pendingIncomingCount > 0 && !isFiltering" class="section">
        <h2 v-if="!isRequestsView" class="section-label">Requests <span class="count-badge">{{ requestsStore.pendingIncomingCount }}</span></h2>
        <RequestCard v-for="req in requestsStore.incoming" :key="req.id" :req="req" />
      </div>
      <EmptyState v-else-if="isRequestsView && chatStore.conversationsLoaded" icon="users" title="No pending requests" text="When someone asks to chat with you, it shows up here." />

      <!-- Section B: Conversations -->
      <template v-if="!isRequestsView">
        <div v-if="!chatStore.conversationsLoaded && !loadError" aria-busy="true" aria-label="Loading chats">
          <div v-for="i in 7" :key="i" class="skeleton-row">
            <span class="skeleton circle" /><span class="lines"><span class="skeleton line" /><span class="skeleton line short" /></span>
          </div>
        </div>
        <EmptyState v-else-if="chatStore.conversationsLoaded && chatStore.conversations.length === 0" title="No chats yet" text="Start a conversation with someone here, or invite a friend.">
          <button type="button" class="btn" @click="showStartModal = true">New conversation</button>
        </EmptyState>
        <EmptyState v-else-if="filteredConvs.length === 0 && chatStore.conversationsLoaded" icon="search" :title="search.trim() ? `No chats match “${search.trim()}”` : 'You\'re all caught up'" />
        <ConversationItem
          v-for="conv in filteredConvs" :key="conv.id" :conv="conv"
          :active="chatStore.activeConversationId === conv.id" @select="$emit('open', conv.id)"
        />
      </template>
    </div>

    <StartChatModal v-if="showStartModal" @close="showStartModal = false" @invite="showStartModal = false; $emit('invite')" />
  </section>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { useChatStore }     from '../stores/chat'
import { useRequestsStore } from '../stores/requests'
import { useAuthStore }     from '../stores/auth'
import ConversationItem from './ConversationItem.vue'
import RequestCard      from './RequestCard.vue'
import StartChatModal   from './StartChatModal.vue'
import AppIcon    from './ui/AppIcon.vue'
import EmptyState from './ui/EmptyState.vue'
import UserAvatar from './ui/UserAvatar.vue'

// `view` follows the phone tab bar: 'chats' or 'requests'
const props = defineProps({ view: { type: String, default: 'chats' } })
defineEmits(['open', 'invite'])

const chatStore     = useChatStore()
const requestsStore = useRequestsStore()
const authStore     = useAuthStore()

const search         = ref('')
const unreadOnly     = ref(false)
const showStartModal = ref(false)
const scrollBodyRef  = ref(null)
const refreshing     = ref(false)
const loadError      = ref(false)

const isRequestsView = computed(() => props.view === 'requests')
const isFiltering    = computed(() => !isRequestsView.value && (unreadOnly.value || !!search.value.trim()))
const unreadChats    = computed(() => chatStore.conversations.filter(c => c.unread_count > 0).length)

async function load() {
  loadError.value = false
  try {
    await Promise.all([chatStore.loadConversations(), requestsStore.loadIncoming()])
    chatStore.conversations.forEach(c => chatStore.subscribeToConversation(c.id))
  } catch {
    loadError.value = true
  }
}

onMounted(() => {
  load()
  chatStore.watchConnectionState()
  requestsStore.subscribeToUserChannel()
})

const filteredConvs = computed(() => {
  const q = search.value.trim().toLowerCase()
  return chatStore.conversations.filter(c =>
    (!q || c.other_user.name.toLowerCase().includes(q)) &&
    // Keep the open chat visible: reading it clears its unread count
    (!unreadOnly.value || c.unread_count > 0 || c.id === chatStore.activeConversationId)
  )
})

// ── Pull to refresh ────────────────────────────────────────────────────────

let touchStartY = 0
let pulling     = false

function onTouchStart(e) {
  if (scrollBodyRef.value?.scrollTop === 0) {
    touchStartY = e.touches[0].clientY
    pulling = true
  }
}

function onTouchMove(e) {
  if (!pulling) return
  const delta = e.touches[0].clientY - touchStartY
  if (delta < 0) pulling = false
}

async function onTouchEnd(e) {
  if (!pulling) return
  const delta = e.changedTouches[0].clientY - touchStartY
  pulling = false
  if (delta > 70 && !refreshing.value) {
    refreshing.value = true
    await load()
    refreshing.value = false
  }
}
</script>

<style scoped>
.sidebar { display: flex; flex-direction: column; background: var(--surface); overflow: hidden; }
.sidebar-header { display: flex; align-items: center; gap: var(--sp-2); min-height: var(--bar-height); padding: 0 var(--sp-3) 0 var(--sp-2); flex-shrink: 0; }
.profile-link { text-decoration: none; display: grid; place-items: center; width: var(--tap); height: var(--tap); border-radius: 50%; }
.sidebar-title { flex: 1; min-width: 0; font-size: var(--text-xl); font-weight: 700; }
.admin-link { padding: 0 var(--sp-2); font-size: var(--text-sm); }

.tools { padding: 0 var(--sp-4) var(--sp-2); }
.search { position: relative; }
.search svg { position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%); color: var(--text-subtle); pointer-events: none; }
.search .input { padding-left: 2.375rem; border-color: transparent; border-radius: var(--radius-full); background: var(--surface-hover); }
.filters { display: flex; gap: var(--sp-2); padding-top: var(--sp-2); }
.chip { min-height: 2rem; padding: 0 var(--sp-3); border: 1px solid var(--border); border-radius: var(--radius-full); font-size: var(--text-sm); font-weight: 600; color: var(--text-muted); }
.chip[aria-pressed='true'] { background: var(--brand-soft); border-color: transparent; color: var(--brand); }
@media (pointer: coarse), (max-width: 767px) { .chip { min-height: 2.5rem; } }

.scroll-body { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding-bottom: var(--sp-2); display: flex; flex-direction: column; }
.scroll-body > * { flex-shrink: 0; }
.refreshing { display: flex; justify-content: center; padding: var(--sp-2); color: var(--brand); }
.section { padding-bottom: var(--sp-2); margin-bottom: var(--sp-2); border-bottom: 1px solid var(--border); }
.section-label { display: flex; align-items: center; gap: var(--sp-2); padding: var(--sp-2) var(--sp-4) 0; font-size: var(--text-sm); color: var(--text-muted); }
.load-error { display: flex; align-items: center; justify-content: space-between; gap: var(--sp-2); margin: var(--sp-2) var(--sp-4); }

.skeleton-row { display: flex; align-items: center; gap: var(--sp-3); padding: 0.625rem var(--sp-4); }
.circle { width: 3rem; height: 3rem; border-radius: 50%; }
.lines { flex: 1; display: grid; gap: var(--sp-2); }
.line { height: 0.75rem; width: 55%; }
.line.short { width: 80%; }
</style>
