<template>
  <div class="admin">
    <header class="admin-header">
      <div class="bar">
        <h1>Admin</h1>
        <RouterLink :to="{ name: 'chat' }" class="btn btn-ghost"><AppIcon name="chat" :size="18" /> Chats</RouterLink>
        <button type="button" class="btn btn-ghost" :disabled="loggingOut" @click="handleLogout">
          <AppIcon name="logout" :size="18" /> {{ loggingOut ? 'Logging out…' : 'Log out' }}
        </button>
      </div>
      <nav class="bar tabs" aria-label="Admin sections">
        <RouterLink v-for="tab in TABS" :key="tab.id" :to="{ name: `admin-${tab.id}` }" class="tab" :class="{ active: activeTab === tab.id }" :aria-current="activeTab === tab.id ? 'page' : undefined">
          {{ tab.label }}
          <span v-if="tab.id === 'approval' && adminStore.pendingUsers.length > 0" class="count-badge">{{ adminStore.pendingUsers.length }}</span>
        </RouterLink>
      </nav>
    </header>

    <main class="page-scroll">
      <div class="bar content">
        <ApprovalTab v-if="activeTab === 'approval'" />
        <UsersTab    v-else-if="activeTab === 'users'" />
        <InvitesTab  v-else-if="activeTab === 'invites'" />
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
import AppIcon      from '../components/ui/AppIcon.vue'

const route      = useRoute()
const router     = useRouter()
const authStore  = useAuthStore()
const adminStore = useAdminStore()
const loggingOut = ref(false)

const TABS = [
  { id: 'approval', label: 'Approvals' },
  { id: 'users',    label: 'Users' },
  { id: 'invites',  label: 'Invites' },
]

const activeTab = computed(() => {
  if (route.path === '/admin/users')   return 'users'
  if (route.path === '/admin/invites') return 'invites'
  return 'approval'
})

async function handleLogout() {
  loggingOut.value = true
  await authStore.logout().catch(() => {}) // signed out locally either way
  router.push({ name: 'login' })
}
</script>

<style scoped>
.admin { flex: 1; min-height: 0; display: flex; flex-direction: column; }
.admin-header { flex-shrink: 0; background: var(--surface); border-bottom: 1px solid var(--border); }
/* Full-width bars with their contents capped and centred */
.bar { display: flex; align-items: center; width: 100%; max-width: 72rem; margin: 0 auto; padding: 0 clamp(0.75rem, 3vw, 1.5rem); }
.bar h1 { flex: 1; padding-left: var(--sp-1); font-size: var(--text-xl); }
.bar > .btn { padding: 0 var(--sp-3); }
.admin-header .bar:first-child { min-height: var(--bar-height); }
.tab { display: inline-flex; align-items: center; gap: var(--sp-2); min-height: 2.75rem; padding: 0 var(--sp-3); border-bottom: 3px solid transparent; color: var(--text-muted); font-weight: 600; text-decoration: none; }
.tab:hover { color: var(--brand); }
.tab:focus-visible { outline-offset: -2px; }
.tab.active { color: var(--brand); border-color: var(--brand); }
.content { display: block; padding-top: var(--sp-4); padding-bottom: calc(var(--sp-6) + var(--safe-bottom)); }
</style>
