<template>
  <div class="sidebar">
    <div class="sidebar-header">
      <RouterLink to="/profile" class="profile-link" title="Profile">
        <div class="header-avatar">
          <img v-if="authStore.user?.avatar_url" :src="authStore.user.avatar_url" alt="" class="avatar-img" />
          <span v-else>{{ myInitials }}</span>
        </div>
      </RouterLink>
      <span class="sidebar-title">Chats</span>
      <RouterLink
        v-if="authStore.user?.role === 'admin'"
        to="/admin"
        class="admin-link"
        title="Admin dashboard"
      >Admin</RouterLink>
      <button class="icon-btn" title="New conversation" @click="showStartModal = true">＋</button>
    </div>

    <div class="search-wrap">
      <input v-model="searchRaw" type="search" class="search-input" placeholder="Search…" />
    </div>

    <!-- Scroll body with pull-to-refresh -->
    <div
      class="scroll-body"
      ref="scrollBodyRef"
      @touchstart="onTouchStart"
      @touchmove="onTouchMove"
      @touchend="onTouchEnd"
    >
      <div v-if="refreshing" class="refresh-indicator">Refreshing…</div>

      <!-- Section A: Incoming requests -->
      <div v-if="requestsStore.pendingIncomingCount > 0" ref="requestsSectionRef" class="section">
        <div class="section-label">
          Requests
          <span class="badge">{{ requestsStore.pendingIncomingCount }}</span>
        </div>
        <RequestCard
          v-for="req in requestsStore.incoming"
          :key="req.id"
          :req="req"
          @accepted="onRequestAccepted"
          @rejected="onRequestRejected(req.id)"
        />
      </div>

      <!-- Section B: Conversations -->
      <div class="section conv-section">
        <div v-if="filteredConvs.length === 0" class="empty-msg">
          <template v-if="chatStore.conversations.length === 0">
            No chats yet. Tap ＋ to start a new conversation or invite a friend.
          </template>
          <template v-else>No matches.</template>
        </div>
        <ConversationItem
          v-for="conv in filteredConvs"
          :key="conv.id"
          :conv="conv"
          :active="chatStore.activeConversationId === conv.id"
          @select="$emit('open', conv.id)"
        />
      </div>
    </div>

    <StartChatModal v-if="showStartModal" @close="showStartModal = false" />
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { useChatStore }     from '../stores/chat'
import { useRequestsStore } from '../stores/requests'
import { useAuthStore }     from '../stores/auth'
import ConversationItem from './ConversationItem.vue'
import RequestCard      from './RequestCard.vue'
import StartChatModal   from './StartChatModal.vue'

defineEmits(['open'])

const chatStore     = useChatStore()
const requestsStore = useRequestsStore()
const authStore     = useAuthStore()

const searchRaw      = ref('')
const search         = ref('')
const showStartModal = ref(false)

const scrollBodyRef     = ref(null)
const requestsSectionRef = ref(null)
const refreshing        = ref(false)

const myInitials = computed(() =>
  (authStore.user?.name ?? '').split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()
)

// Debounced search (300ms)
let searchTimer = null
watch(searchRaw, val => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => { search.value = val }, 300)
})

onMounted(async () => {
  await Promise.all([
    chatStore.loadConversations(),
    requestsStore.loadIncoming(),
  ])
  chatStore.watchConnectionState()
  requestsStore.subscribeToUserChannel()

  chatStore.conversations.forEach(c => chatStore.subscribeToConversation(c.id))
})

const filteredConvs = computed(() => {
  const q = search.value.toLowerCase()
  if (!q) return chatStore.conversations
  return chatStore.conversations.filter(c =>
    c.other_user.name.toLowerCase().includes(q)
  )
})

function onRequestAccepted() {
  // The ConversationStarted WebSocket event handled in requests store adds it to chat store
}

function onRequestRejected(id) {
  requestsStore.incoming.value = requestsStore.incoming.filter(r => r.id !== id)
}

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
    try {
      await chatStore.loadConversations()
      await requestsStore.loadIncoming()
    } finally {
      refreshing.value = false
    }
  }
}

// ── Exposed for BottomNav "Requests" tab ───────────────────────────────────

function scrollToRequests() {
  requestsSectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

defineExpose({ scrollToRequests })
</script>

<style scoped>
.sidebar {
  display: flex; flex-direction: column;
  background: white; border-right: 1px solid #e5e7eb;
  height: 100%; overflow: hidden;
}

.sidebar-header {
  display: flex; align-items: center; gap: 0.75rem;
  padding: 0.875rem 1rem; border-bottom: 1px solid #e5e7eb;
}
.profile-link { flex-shrink: 0; line-height: 0; }
.header-avatar {
  width: 2rem; height: 2rem; border-radius: 50%;
  background: #dbeafe; color: #1d4ed8;
  font-size: 0.6875rem; font-weight: 700;
  display: flex; align-items: center; justify-content: center;
  overflow: hidden;
}
.header-avatar .avatar-img { width: 100%; height: 100%; object-fit: cover; }
.sidebar-title { font-weight: 700; font-size: 1.0625rem; flex: 1; }
.icon-btn {
  width: 2rem; height: 2rem; border-radius: 50%;
  background: #eff6ff; color: #0C447C;
  border: none; font-size: 1.125rem; cursor: pointer; font-weight: 700;
  display: flex; align-items: center; justify-content: center;
}
.icon-btn:hover { background: #dbeafe; }

.admin-link {
  flex-shrink: 0;
  font-size: 0.8125rem; font-weight: 600;
  color: #0C447C; text-decoration: none;
  padding: 0.25rem 0.5rem; border-radius: 0.375rem;
  background: #eff6ff;
}
.admin-link:hover { background: #dbeafe; }

.search-wrap { padding: 0.5rem 0.75rem; border-bottom: 1px solid #e5e7eb; }
.search-input {
  width: 100%; padding: 0.375rem 0.625rem;
  border: 1px solid #e5e7eb; border-radius: 9999px;
  font-size: 0.875rem; background: #f9fafb;
}

.scroll-body { flex: 1; overflow-y: auto; -webkit-overflow-scrolling: touch; }
.refresh-indicator {
  text-align: center; padding: 0.5rem; font-size: 0.8125rem; color: #6b7280;
}

.section { flex-shrink: 0; }

.section-label {
  display: flex; align-items: center; gap: 0.375rem;
  padding: 0.375rem 1rem; font-size: 0.75rem;
  font-weight: 600; color: #6b7280; text-transform: uppercase; letter-spacing: 0.05em;
}
.badge {
  background: #ef4444; color: white;
  font-size: 0.625rem; padding: 0.0625rem 0.3125rem;
  border-radius: 9999px; font-weight: 700;
}

.empty-msg { padding: 1.5rem 1rem; color: #6b7280; font-size: 0.875rem; text-align: center; line-height: 1.5; }
</style>
