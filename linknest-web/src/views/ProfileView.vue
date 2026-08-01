<template>
  <div class="profile-page">
    <div class="profile-card">
      <h1 class="page-title">Profile</h1>

      <!-- ── Avatar ─────────────────────────────────────────────── -->
      <section class="section">
        <div class="avatar-wrap">
          <div class="avatar-circle">
            <img v-if="previewUrl || authStore.user?.avatar_url"
                 :src="previewUrl || authStore.user?.avatar_url"
                 alt="Avatar" class="avatar-img" />
            <span v-else class="avatar-initials">{{ initials }}</span>
          </div>
          <div class="avatar-actions">
            <label class="btn-link" style="cursor:pointer;">
              Change photo
              <input
                type="file" accept="image/jpeg,image/png,image/webp"
                class="hidden-input" @change="onAvatarPick"
              />
            </label>
            <button
              v-if="authStore.user?.avatar_url"
              class="btn-link danger"
              :disabled="avatarLoading"
              @click="removeAvatar"
            >Remove</button>
          </div>
          <p v-if="avatarError" class="field-error">{{ avatarError }}</p>
        </div>
      </section>

      <!-- ── Display name ───────────────────────────────────────── -->
      <section class="section">
        <label class="field-label">Display name</label>
        <div class="inline-edit">
          <input
            v-model="nameValue"
            class="field-input"
            maxlength="100"
            @keydown.enter.prevent="saveName"
            @blur="saveName"
          />
          <span v-if="nameSaved" class="saved-badge">Saved ✓</span>
        </div>
        <p v-if="nameError" class="field-error">{{ nameError }}</p>
      </section>

      <!-- ── Email (read-only) ──────────────────────────────────── -->
      <section class="section">
        <label class="field-label">Email</label>
        <p class="field-readonly">{{ authStore.user?.email }}</p>
      </section>

      <!-- ── Change password ────────────────────────────────────── -->
      <section class="section">
        <div class="section-header" @click="showPwForm = !showPwForm">
          <span class="field-label" style="cursor:pointer;">Change password</span>
          <span class="chevron">{{ showPwForm ? '▲' : '▼' }}</span>
        </div>
        <form v-if="showPwForm" @submit.prevent="changePassword" class="pw-form">
          <input
            v-model="pw.current"
            type="password"
            class="field-input"
            placeholder="Current password"
            autocomplete="current-password"
          />
          <input
            v-model="pw.next"
            type="password"
            class="field-input"
            placeholder="New password (min 8 chars)"
            autocomplete="new-password"
          />
          <input
            v-model="pw.confirm"
            type="password"
            class="field-input"
            placeholder="Confirm new password"
            autocomplete="new-password"
          />
          <p v-if="pwError"   class="field-error">{{ pwError }}</p>
          <p v-if="pwSuccess" class="field-success">{{ pwSuccess }}</p>
          <button class="btn-primary" type="submit" :disabled="pwLoading">
            {{ pwLoading ? 'Saving…' : 'Update password' }}
          </button>
        </form>
      </section>

      <!-- ── Account info ───────────────────────────────────────── -->
      <section class="section">
        <label class="field-label">Account</label>
        <div class="meta-row">
          <span class="meta-key">Role</span>
          <span class="meta-val">{{ authStore.user?.role }}</span>
        </div>
        <div class="meta-row">
          <span class="meta-key">Status</span>
          <span class="meta-val">{{ authStore.user?.status === 2 ? 'Active' : 'Inactive' }}</span>
        </div>
        <div class="meta-row">
          <span class="meta-key">Member since</span>
          <span class="meta-val">{{ memberSince }}</span>
        </div>
      </section>

      <!-- ── Notifications ─────────────────────────────────────── -->
      <section v-if="push.shouldShowPrompt()" class="section push-banner">
        <div class="push-text">
          <strong>Enable notifications</strong>
          <span>Get alerted when you receive a message.</span>
        </div>
        <div class="push-actions">
          <button class="btn-primary" @click="push.enable()">Enable</button>
          <button class="btn-link" @click="push.dismissFor7Days()">Not now</button>
        </div>
      </section>

      <!-- ── Blocked users ──────────────────────────────────────── -->
      <section class="section">
        <label class="field-label">Blocked users</label>
        <p v-if="blockedLoading" class="muted">Loading…</p>
        <p v-else-if="blockedUsers.length === 0" class="muted">No blocked users.</p>
        <ul v-else class="blocked-list">
          <li v-for="u in blockedUsers" :key="u.id" class="blocked-item">
            <div class="blocked-avatar">
              <img v-if="u.avatar_url" :src="u.avatar_url" alt="" class="avatar-img" />
              <span v-else>{{ u.name.slice(0,2).toUpperCase() }}</span>
            </div>
            <div class="blocked-info">
              <span class="blocked-name">{{ u.name }}</span>
              <span class="blocked-since">Blocked {{ formatDate(u.blocked_since) }}</span>
            </div>
            <button class="btn-link" @click="unblockUser(u.id)">Unblock</button>
          </li>
        </ul>
        <p v-if="blockedUsers.length" class="muted small">
          Unblocking does not reconnect — you'll need to send a new chat request.
        </p>
      </section>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useAuthStore } from '../stores/auth'
import { usePush }      from '../composables/usePush'
import api              from '../utils/api'

const push = usePush()

const authStore = useAuthStore()

// ── Avatar ─────────────────────────────────────────────────────────────────

const previewUrl   = ref(null)
const avatarLoading = ref(false)
const avatarError   = ref('')

function onAvatarPick(e) {
  const file = e.target.files[0]
  if (!file) return
  if (file.size > 2 * 1024 * 1024) {
    avatarError.value = 'File must be under 2 MB.'
    return
  }
  avatarError.value = ''
  previewUrl.value = URL.createObjectURL(file)
  uploadAvatar(file)
}

async function uploadAvatar(file) {
  avatarLoading.value = true
  avatarError.value   = ''
  const form = new FormData()
  form.append('avatar', file)
  try {
    const res = await api.post('/api/profile/avatar', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    if (res.data.success) {
      authStore.user.avatar_url = res.data.data.avatar_url
      previewUrl.value = null
    } else {
      avatarError.value = res.data.message ?? 'Upload failed.'
    }
  } catch (err) {
    avatarError.value = err.response?.data?.message ?? 'Upload failed.'
  } finally {
    avatarLoading.value = false
  }
}

async function removeAvatar() {
  avatarLoading.value = true
  avatarError.value   = ''
  try {
    const res = await api.delete('/api/profile/avatar')
    if (res.data.success) {
      authStore.user.avatar_url = res.data.data.avatar_url
      previewUrl.value = null
    }
  } catch {
    avatarError.value = 'Failed to remove avatar.'
  } finally {
    avatarLoading.value = false
  }
}

// ── Display name ───────────────────────────────────────────────────────────

const nameValue = ref(authStore.user?.name ?? '')
const nameError = ref('')
const nameSaved = ref(false)
let nameSavedTimer = null

async function saveName() {
  const trimmed = nameValue.value.trim()
  if (trimmed === authStore.user?.name) return
  if (trimmed.length < 2 || trimmed.length > 100) {
    nameError.value = 'Name must be 2–100 characters.'
    return
  }
  nameError.value = ''
  try {
    const res = await api.patch('/api/profile', { name: trimmed })
    if (res.data.success) {
      authStore.user.name = res.data.data.name
      nameSaved.value = true
      clearTimeout(nameSavedTimer)
      nameSavedTimer = setTimeout(() => { nameSaved.value = false }, 2000)
    } else {
      nameError.value = res.data.message ?? 'Save failed.'
    }
  } catch (err) {
    nameError.value = err.response?.data?.message ?? 'Save failed.'
  }
}

// ── Password ───────────────────────────────────────────────────────────────

const showPwForm = ref(false)
const pw         = ref({ current: '', next: '', confirm: '' })
const pwError    = ref('')
const pwSuccess  = ref('')
const pwLoading  = ref(false)

async function changePassword() {
  pwError.value   = ''
  pwSuccess.value = ''
  if (pw.value.next !== pw.value.confirm) {
    pwError.value = 'Passwords do not match.'
    return
  }
  if (pw.value.next.length < 8) {
    pwError.value = 'New password must be at least 8 characters.'
    return
  }
  pwLoading.value = true
  try {
    const res = await api.post('/api/profile/password', {
      current_password:      pw.value.current,
      password:              pw.value.next,
      password_confirmation: pw.value.confirm,
    })
    if (res.data.success) {
      pwSuccess.value = res.data.message ?? 'Password updated. Other devices have been logged out.'
      pw.value = { current: '', next: '', confirm: '' }
      showPwForm.value = false
    } else {
      pwError.value = res.data.message ?? 'Update failed.'
    }
  } catch (err) {
    pwError.value = err.response?.data?.message ?? 'Update failed.'
  } finally {
    pwLoading.value = false
  }
}

// ── Blocked users ──────────────────────────────────────────────────────────

const blockedUsers   = ref([])
const blockedLoading = ref(true)

onMounted(async () => {
  try {
    const res = await api.get('/api/profile/blocked')
    if (res.data.success) blockedUsers.value = res.data.data
  } finally {
    blockedLoading.value = false
  }
})

async function unblockUser(userId) {
  await api.delete(`/api/profile/blocked/${userId}`)
  blockedUsers.value = blockedUsers.value.filter(u => u.id !== userId)
}

// ── Computed helpers ───────────────────────────────────────────────────────

const initials = computed(() => {
  const name = authStore.user?.name ?? ''
  return name.split(' ').map(w => w[0]).slice(0, 2).join('').toUpperCase()
})

const memberSince = computed(() => {
  const d = authStore.user?.created_at
  if (!d) return '—'
  return new Date(d).toLocaleDateString([], { year: 'numeric', month: 'long', day: 'numeric' })
})

function formatDate(iso) {
  if (!iso) return ''
  return new Date(iso).toLocaleDateString([], { year: 'numeric', month: 'short', day: 'numeric' })
}
</script>

<style scoped>
.profile-page {
  min-height: 100vh; background: #f9fafb;
  display: flex; justify-content: center;
  padding: 2rem 1rem;
}

.profile-card {
  width: 100%; max-width: 480px;
  display: flex; flex-direction: column; gap: 0;
}

.page-title {
  font-size: 1.375rem; font-weight: 700;
  color: #111827; margin-bottom: 1.5rem;
}

.section {
  background: white; border-radius: 0.75rem;
  padding: 1.25rem 1.5rem; margin-bottom: 1rem;
  border: 1px solid #e5e7eb;
}

.field-label {
  display: block; font-size: 0.75rem; font-weight: 600;
  color: #6b7280; text-transform: uppercase; letter-spacing: 0.05em;
  margin-bottom: 0.5rem;
}

.field-input {
  width: 100%; padding: 0.5rem 0.75rem;
  border: 1px solid #d1d5db; border-radius: 0.5rem;
  font-size: 0.9375rem; font-family: inherit;
  box-sizing: border-box;
}
.field-input:focus { outline: none; border-color: #0C447C; }

.field-readonly {
  font-size: 0.9375rem; color: #374151; margin: 0;
}

.field-error   { font-size: 0.8125rem; color: #dc2626; margin: 0.375rem 0 0; }
.field-success { font-size: 0.8125rem; color: #16a34a; margin: 0.375rem 0 0; }

/* Avatar */
.avatar-wrap { display: flex; flex-direction: column; align-items: center; gap: 0.75rem; }
.avatar-circle {
  width: 5rem; height: 5rem; border-radius: 50%;
  background: #dbeafe; color: #1d4ed8;
  font-size: 1.5rem; font-weight: 700;
  display: flex; align-items: center; justify-content: center;
  overflow: hidden;
}
.avatar-img { width: 100%; height: 100%; object-fit: cover; }
.avatar-actions { display: flex; gap: 1rem; }
.hidden-input   { display: none; }

/* Inline name edit */
.inline-edit { display: flex; align-items: center; gap: 0.75rem; }
.saved-badge { font-size: 0.8125rem; color: #16a34a; white-space: nowrap; }

/* Password form */
.section-header {
  display: flex; justify-content: space-between; align-items: center;
}
.chevron { color: #9ca3af; font-size: 0.75rem; }
.pw-form { display: flex; flex-direction: column; gap: 0.625rem; margin-top: 0.875rem; }

/* Account meta */
.meta-row { display: flex; justify-content: space-between; padding: 0.25rem 0; }
.meta-key { font-size: 0.875rem; color: #6b7280; }
.meta-val { font-size: 0.875rem; color: #111827; font-weight: 500; }

/* Blocked list */
.blocked-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 0.625rem; }
.blocked-item { display: flex; align-items: center; gap: 0.75rem; }
.blocked-avatar {
  width: 2.25rem; height: 2.25rem; border-radius: 50%; flex-shrink: 0;
  background: #f3f4f6; color: #4b5563;
  font-size: 0.75rem; font-weight: 700;
  display: flex; align-items: center; justify-content: center; overflow: hidden;
}
.blocked-info { flex: 1; display: flex; flex-direction: column; }
.blocked-name  { font-size: 0.875rem; font-weight: 600; color: #111827; }
.blocked-since { font-size: 0.75rem; color: #9ca3af; }

/* Generic helpers */
.btn-primary {
  padding: 0.5rem 1rem; background: #0C447C; color: white;
  border: none; border-radius: 0.5rem; cursor: pointer;
  font-size: 0.875rem; font-weight: 500; align-self: flex-start;
  transition: background 0.15s;
}
.btn-primary:hover:not(:disabled) { background: #0a3a6b; }
.btn-primary:disabled { opacity: 0.5; cursor: not-allowed; }

.btn-link {
  background: none; border: none; cursor: pointer;
  color: #0C447C; font-size: 0.875rem; padding: 0;
  text-decoration: underline;
}
.btn-link:hover    { color: #0a3a6b; }
.btn-link.danger   { color: #dc2626; }
.btn-link:disabled { opacity: 0.5; cursor: not-allowed; }

.muted       { font-size: 0.875rem; color: #9ca3af; margin: 0; }
.muted.small { font-size: 0.75rem; margin-top: 0.5rem; }

.push-banner { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
.push-text   { display: flex; flex-direction: column; gap: 0.125rem; }
.push-text strong { font-size: 0.9375rem; color: #111827; }
.push-text span   { font-size: 0.8125rem; color: #6b7280; }
.push-actions     { display: flex; align-items: center; gap: 0.75rem; flex-shrink: 0; }
</style>
