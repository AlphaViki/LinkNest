<template>
  <AuthLayout v-if="tokenStatus === 'loading'" title="Checking your invite">
    <div class="stack" role="status"><span class="spinner" aria-hidden="true" /><span class="sr-only">Loading</span></div>
  </AuthLayout>

  <AuthLayout v-else-if="tokenStatus === 'invalid'" title="This invite doesn't work" subtitle="The link is invalid or has expired. Ask the person who invited you to send a new one.">
    <div class="stack"><RouterLink to="/login" class="btn btn-secondary btn-block">Go to log in</RouterLink></div>
  </AuthLayout>

  <AuthLayout v-else title="Create your account" :subtitle="`Invited by ${inviterName}`">
    <form @submit.prevent="handleRegister">
      <div class="field">
        <label for="reg-email" class="field-label">Email</label>
        <input id="reg-email" type="email" :value="inviteEmail" readonly class="input" autocomplete="username" />
      </div>
      <div class="field">
        <label for="reg-name" class="field-label">Full name</label>
        <input id="reg-name" v-model="name" type="text" required minlength="2" maxlength="100" class="input" autocomplete="name" />
        <span v-if="fieldErrors.name" class="field-error" role="alert">{{ fieldErrors.name[0] }}</span>
      </div>
      <div class="field">
        <label for="reg-password" class="field-label">Password (at least 8 characters)</label>
        <PasswordInput id="reg-password" v-model="password" required minlength="8" autocomplete="new-password" />
        <span v-if="fieldErrors.password" class="field-error" role="alert">{{ fieldErrors.password[0] }}</span>
      </div>
      <div class="field">
        <label for="reg-confirm" class="field-label">Confirm password</label>
        <PasswordInput id="reg-confirm" v-model="passwordConfirm" required minlength="8" autocomplete="new-password" />
        <span v-if="fieldErrors.confirm" class="field-error" role="alert">{{ fieldErrors.confirm[0] }}</span>
      </div>
      <div v-if="error" class="notice notice-error" role="alert">{{ error }}</div>
      <button type="submit" class="btn btn-block" :disabled="authStore.isLoading">
        {{ authStore.isLoading ? 'Creating account…' : 'Create account' }}
      </button>
    </form>
  </AuthLayout>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import api from '../utils/api'
import AuthLayout from '../components/ui/AuthLayout.vue'
import PasswordInput from '../components/ui/PasswordInput.vue'

const route      = useRoute()
const router     = useRouter()
const authStore  = useAuthStore()

const tokenStatus    = ref('loading')
const inviteEmail    = ref('')
const inviterName    = ref('')
const inviteToken    = ref('')

const name            = ref('')
const password        = ref('')
const passwordConfirm = ref('')
const error           = ref('')
const fieldErrors     = ref({})

onMounted(async () => {
  const token = route.query.token
  if (!token) { tokenStatus.value = 'invalid'; return }

  try {
    const res = await api.get(`/api/invites/validate/${token}`)
    if (res.data.success) {
      inviteToken.value  = token
      inviteEmail.value  = res.data.data.email
      inviterName.value  = res.data.data.inviter_name
      tokenStatus.value  = 'valid'
    } else {
      tokenStatus.value = 'invalid'
    }
  } catch {
    tokenStatus.value = 'invalid'
  }
})

async function handleRegister() {
  error.value       = ''
  fieldErrors.value = {}
  if (password.value !== passwordConfirm.value) {
    fieldErrors.value = { confirm: ['Passwords do not match.'] }
    return
  }

  try {
    const result = await authStore.register(
      inviteToken.value,
      name.value,
      password.value,
      passwordConfirm.value
    )
    if (result.success) {
      router.push({ name: 'pending' })
    } else if (result.errors) {
      fieldErrors.value = result.errors
    } else {
      error.value = result.message || 'Registration failed.'
    }
  } catch (e) {
    const data = e.response?.data
    if (data?.errors)  fieldErrors.value = data.errors
    else               error.value = data?.message || 'Could not create your account. Please try again.'
  }
}
</script>
