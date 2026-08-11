<template>
  <div class="admin-layout">
    <header class="admin-header">
      <div class="admin-bar-inner">
        <span class="admin-brand">{{ APP_NAME }} Admin</span>
        <div class="admin-header-actions">
          <button class="chats-btn" @click="router.push({ name: 'chat' })">My Chats</button>
          <button class="logout-btn" @click="handleLogout" :disabled="loggingOut">
            {{ loggingOut ? 'Logging out…' : 'Log out' }}
          </button>
        </div>
      </div>
    </header>

    <nav class="admin-tabs">
      <div class="admin-bar-inner admin-tabs-inner">
        <router-link :to="{ name: 'admin-approval' }" class="tab-link" :class="{ active: activeTab === 'approval' }">
          Approval
          <span v-if="adminStore.pendingUsers.length > 0" class="badge">{{ adminStore.pendingUsers.length }}</span>
        </router-link>
        <router-link :to="{ name: 'admin-users' }"    class="tab-link" :class="{ active: activeTab === 'users' }">Users</router-link>
        <router-link :to="{ name: 'admin-invites' }"  class="tab-link" :class="{ active: activeTab === 'invites' }">Invites</router-link>
        <router-link :to="{ name: 'admin-chat' }"     class="tab-link" :class="{ active: activeTab === 'chat' }">Chat</router-link>
      </div>
    </nav>

    <main class="admin-content">
      <div class="admin-content-inner">
        <ApprovalTab v-if="activeTab === 'approval'" />
        <UsersTab    v-else-if="activeTab === 'users'" />
        <InvitesTab  v-else-if="activeTab === 'invites'" />
        <ChatTab v-else-if="activeTab === 'chat'" />
      </div>
    </main>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useAdminStore } from '../stores/admin'
import ApprovalTab  from '../components/ApprovalTab.vue'
import UsersTab     from '../components/UsersTab.vue'
import InvitesTab   from '../components/InvitesTab.vue'
import ChatTab      from '../components/ChatTab.vue'
import { APP_NAME } from '../utils/appName'

const route      = useRoute()
const router     = useRouter()
const authStore  = useAuthStore()
const adminStore = useAdminStore()
const loggingOut = ref(false)

const activeTab = computed(() => {
  if (route.path === '/admin/users')   return 'users'
  if (route.path === '/admin/invites') return 'invites'
  if (route.path === '/admin/chat')    return 'chat'
  return 'approval'
})

async function handleLogout() {
  loggingOut.value = true
  await authStore.logout()
  router.push({ name: 'login' })
}
</script>

<style scoped>
.admin-layout {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: #f3f4f6;
}

.admin-header {
  background: #0C447C;
  color: white;
}

/* Full-width bars, but their contents are capped and centered. */
.admin-bar-inner {
  width: 100%;
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 1.5rem;
}
.admin-header .admin-bar-inner {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding-top: 0.875rem;
  padding-bottom: 0.875rem;
}
.admin-tabs-inner { display: flex; }

.admin-brand { font-weight: 700; font-size: 1.125rem; }

.admin-header-actions { display: flex; align-items: center; gap: 0.5rem; }

.logout-btn {
  background: rgba(255,255,255,0.9);
  border: none;
  color: #0C447C;
  padding: 0.375rem 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  font-weight: 500;
  cursor: pointer;
}
.logout-btn:hover    { background: white; }
.logout-btn:disabled { opacity: 0.6; cursor: not-allowed; }

.chats-btn {
  background: transparent;
  border: 1px solid rgba(255,255,255,0.7);
  color: white;
  padding: 0.375rem 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
  font-weight: 500;
  cursor: pointer;
}
.chats-btn:hover { background: rgba(255,255,255,0.15); }

.admin-tabs {
  background: white;
  border-bottom: 1px solid #e5e7eb;
}

.tab-link {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  padding: 0.875rem 1rem;
  font-size: 0.9375rem;
  color: #4b5563;
  text-decoration: none;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  transition: color 0.15s, border-color 0.15s;
}
.tab-link:hover  { color: #0C447C; }
.tab-link.active { color: #0C447C; border-bottom-color: #0C447C; font-weight: 600; }

.badge {
  background: #ef4444;
  color: white;
  font-size: 0.6875rem;
  font-weight: 700;
  padding: 0.125rem 0.4rem;
  border-radius: 9999px;
  min-width: 1.125rem;
  text-align: center;
}

.admin-content { flex: 1; padding: 1.5rem; overflow: hidden; }
.admin-content:has(.chat-mod) { padding: 0; }

.admin-content-inner { width: 100%; max-width: 1200px; margin: 0 auto; }
/* Chat moderation fills the full area rather than the capped column. */
.admin-content:has(.chat-mod) .admin-content-inner { max-width: none; }
</style>
