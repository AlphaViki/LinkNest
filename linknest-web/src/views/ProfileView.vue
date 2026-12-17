<template>
  <div class="profile">
    <header class="page-bar">
      <button type="button" class="icon-btn" aria-label="Back" @click="goBack"><AppIcon name="back" :size="22" /></button>
      <h1>Profile</h1>
    </header>

    <main class="page-scroll">
      <div class="content">
        <!-- ── Photo and name ─────────────────────────────────────── -->
        <section class="card identity">
          <div class="avatar-wrap" :aria-busy="avatarLoading">
            <UserAvatar :name="authStore.user?.name" :src="previewUrl || authStore.user?.avatar_url" size="xl" zoomable />
            <div class="avatar-actions">
              <label class="btn btn-secondary file-label">
                {{ avatarLoading ? 'Saving…' : 'Change photo' }}
                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :disabled="avatarLoading" @change="onAvatarPick" />
              </label>
              <button v-if="hasPhoto" type="button" class="btn btn-danger-quiet" :disabled="avatarLoading" @click="removeAvatar">Remove</button>
            </div>
            <p v-if="avatarError" class="field-error" role="alert">{{ avatarError }}</p>
          </div>

          <div class="field">
            <label for="display-name" class="field-label">Display name</label>
            <input id="display-name" v-model="nameValue" class="input" maxlength="100" autocomplete="name" @keydown.enter.prevent="$event.target.blur()" @blur="saveName" />
            <p v-if="nameError" class="field-error" role="alert">{{ nameError }}</p>
            <p v-else class="hint" role="status">{{ nameSaved ? 'Saved' : 'Saves when you leave the field.' }}</p>
          </div>
        </section>

        <!-- ── Notifications ─────────────────────────────────────── -->
        <section v-if="showPushPrompt" class="card push">
          <div>
            <h2>Turn on notifications</h2>
            <p class="hint">Know when someone messages you.</p>
          </div>
          <div class="push-actions">
            <button type="button" class="btn" @click="enablePush">Turn on</button>
            <button type="button" class="btn btn-ghost" @click="dismissPush">Not now</button>
          </div>
        </section>

        <!-- ── Account info ───────────────────────────────────────── -->
        <section class="card">
          <h2>Account</h2>
          <dl>
            <div><dt>Email</dt><dd>{{ authStore.user?.email }}</dd></div>
            <div><dt>Role</dt><dd>{{ roleLabel }}</dd></div>
            <div><dt>Status</dt><dd>{{ authStore.user?.status === 2 ? 'Active' : 'Inactive' }}</dd></div>
            <div><dt>Member since</dt><dd>{{ formatDate(authStore.user?.created_at) }}</dd></div>
          </dl>
        </section>

        <!-- ── Change password ────────────────────────────────────── -->
        <section class="card">
          <h2>
            <button type="button" class="disclosure" :aria-expanded="showPwForm" @click="showPwForm = !showPwForm">
              Change password <AppIcon name="chevron" />
            </button>
          </h2>
          <form v-if="showPwForm" class="pw-form" @submit.prevent="changePassword">
            <div class="field">
              <label for="pw-current" class="field-label">Current password</label>
              <PasswordInput id="pw-current" v-model="pw.current" required autocomplete="current-password" />
            </div>
            <div class="field">
              <label for="pw-next" class="field-label">New password (at least 8 characters)</label>
              <PasswordInput id="pw-next" v-model="pw.next" required autocomplete="new-password" />
            </div>
            <div class="field">
              <label for="pw-confirm" class="field-label">Confirm new password</label>
              <PasswordInput id="pw-confirm" v-model="pw.confirm" required autocomplete="new-password" />
            </div>
            <p v-if="pwError" class="field-error" role="alert">{{ pwError }}</p>
            <button class="btn" type="submit" :disabled="pwLoading">{{ pwLoading ? 'Saving…' : 'Update password' }}</button>
          </form>
        </section>

        <!-- ── Blocked users ──────────────────────────────────────── -->
        <section class="card">
          <h2>Blocked people</h2>
          <p v-if="blockedLoading" class="hint">Loading…</p>
          <p v-else-if="blockedError" class="field-error">Couldn't load this list.</p>
          <p v-else-if="blockedUsers.length === 0" class="hint">You haven't blocked anyone.</p>
          <template v-else>
            <p class="hint">Unblocking someone reopens your chat, unless they have blocked you.</p>
            <ul class="blocked">
              <li v-for="u in blockedUsers" :key="u.id">
                <UserAvatar :name="u.name" :src="u.avatar_url" />
                <div class="who">
                  <div class="name">{{ u.name }}</div>
                  <div class="hint">Blocked {{ formatDate(u.blocked_since) }}</div>
                </div>
                <button type="button" class="btn btn-secondary" :aria-label="`Unblock ${u.name}`" @click="unblockUser(u)">Unblock</button>
              </li>
            </ul>
          </template>
        </section>

        <button type="button" class="btn btn-danger-quiet btn-block" :disabled="loggingOut" @click="handleLogout">
          <AppIcon name="logout" /> {{ loggingOut ? 'Logging out…' : 'Log out' }}
        </button>
      </div>
    </main>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter }    from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { usePush }      from '../composables/usePush'
import { useToastStore } from '../stores/toast'
import { confirmAction } from '../composables/useConfirm'
import { formatDate }    from '../utils/format'
import { shrinkPhoto }   from '../utils/shrinkPhoto'
import api               from '../utils/api'
import AppIcon       from '../components/ui/AppIcon.vue'
import PasswordInput from '../components/ui/PasswordInput.vue'
import UserAvatar    from '../components/ui/UserAvatar.vue'

const router     = useRouter()
const authStore  = useAuthStore()
const toastStore = useToastStore()

// ── Navigation ─────────────────────────────────────────────────────────────

function goBack() {
  if (window.history.state?.back) router.back()
  else router.replace({ name: 'chat' })
}

const loggingOut = ref(false)

async function handleLogout() {
  const ok = await confirmAction({ title: 'Log out?', message: 'Unsent messages on this device will be discarded.', confirmText: 'Log out' })
  if (!ok) return
  loggingOut.value = true
  await authStore.logout().catch(() => {}) // signed out locally either way
  router.push({ name: 'login' })
}

// ── Notifications ──────────────────────────────────────────────────────────

const push = usePush()
const showPushPrompt = ref(push.shouldShowPrompt())

async function enablePush() {
  await push.enable()
  showPushPrompt.value = push.shouldShowPrompt()
}

function dismissPush() {
  push.dismissFor7Days()
  showPushPrompt.value = false
}

// ── Avatar ─────────────────────────────────────────────────────────────────

const previewUrl   = ref(null)
const avatarLoading = ref(false)
const avatarError   = ref('')

async function onAvatarPick(e) {
  const file = e.target.files[0]
  e.target.value = '' // so the same file can be picked again after an error
  if (!file) return
  avatarError.value   = ''
  avatarLoading.value = true
  let photo
  try {
    photo = await shrinkPhoto(file)
  } catch {
    avatarError.value   = 'Choose a JPG, PNG or WebP photo.'
    avatarLoading.value = false
    return
  }
  previewUrl.value = URL.createObjectURL(photo)
  uploadAvatar(photo)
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
      toastStore.success('Photo updated')
    } else {
      avatarError.value = res.data.message ?? 'Upload failed.'
      previewUrl.value = null
    }
  } catch (err) {
    previewUrl.value = null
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
  if (trimmed === authStore.user?.name) { nameError.value = ''; return }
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
const pwLoading  = ref(false)

async function changePassword() {
  pwError.value   = ''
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
      toastStore.success(res.data.message ?? 'Password updated. Other devices have been logged out.')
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
const blockedError   = ref(false)

onMounted(async () => {
  try {
    const res = await api.get('/api/profile/blocked')
    if (res.data.success) blockedUsers.value = res.data.data
  } catch {
    blockedError.value = true
  } finally {
    blockedLoading.value = false
  }
})

async function unblockUser(user) {
  try {
    await api.delete(`/api/profile/blocked/${user.id}`)
    blockedUsers.value = blockedUsers.value.filter(u => u.id !== user.id)
    toastStore.success(`${user.name} is unblocked.`)
  } catch (err) {
    toastStore.error(err.response?.data?.message ?? 'Could not unblock. Please try again.')
  }
}

// ── Computed helpers ───────────────────────────────────────────────────────

// Accounts without a photo get a generated placeholder, which can't be removed
const hasPhoto  = computed(() => !!authStore.user?.avatar_url && !authStore.user.avatar_url.includes('ui-avatars.com'))
const roleLabel = computed(() => authStore.user?.role === 'admin' ? 'Admin' : 'Member')
</script>

<style scoped>
.profile { flex: 1; min-height: 0; display: flex; flex-direction: column; }
.page-bar h1 { font-size: var(--text-xl); }
.content { display: flex; flex-direction: column; gap: var(--sp-4); max-width: 36rem; margin: 0 auto; padding: var(--sp-4) var(--sp-4) calc(var(--sp-8) + var(--safe-bottom)); }
.card { padding: var(--sp-5); }
h2 { font-size: var(--text-md); }
.hint { font-size: var(--text-sm); color: var(--text-muted); }

.identity { display: flex; flex-direction: column; gap: var(--sp-5); }
.avatar-wrap { display: flex; flex-direction: column; align-items: center; gap: var(--sp-3); }
.avatar-actions { display: flex; gap: var(--sp-2); }
.file-label { position: relative; cursor: pointer; }
.file-label:focus-within { outline: 2px solid var(--brand); outline-offset: 2px; }

.push { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--sp-3); background: var(--brand-soft); }
.push-actions { display: flex; gap: var(--sp-2); }

dl { margin-top: var(--sp-2); }
dl div { display: flex; justify-content: space-between; gap: var(--sp-4); padding: var(--sp-2) 0; border-bottom: 1px solid var(--border); }
dl div:last-child { border-bottom: 0; padding-bottom: 0; }
dt { color: var(--text-muted); flex-shrink: 0; }
dd { text-align: right; overflow-wrap: anywhere; font-weight: 500; }

.disclosure { display: flex; align-items: center; justify-content: space-between; width: calc(100% + 2 * var(--sp-5)); margin: calc(-1 * var(--sp-5)); padding: var(--sp-5); border-radius: var(--radius-md); font-weight: inherit; }
.disclosure svg { transition: transform 0.2s; color: var(--text-muted); }
.disclosure[aria-expanded='true'] svg { transform: rotate(180deg); }
.pw-form { display: flex; flex-direction: column; gap: var(--sp-4); margin-top: var(--sp-5); }
.pw-form .btn[type='submit'] { align-self: flex-start; }

.blocked { list-style: none; margin-top: var(--sp-2); }
.blocked li { display: flex; align-items: center; gap: var(--sp-3); padding: var(--sp-2) 0; }
.who { flex: 1; min-width: 0; }
.name { font-weight: 600; overflow-wrap: anywhere; }
</style>
