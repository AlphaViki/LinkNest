<template>
  <div class="card">
    <h2 style="margin-bottom:1.5rem;text-align:center;">Create your account</h2>

    <div v-if="tokenStatus === 'loading'" style="text-align:center;color:#6b7280;">
      Validating invite link…
    </div>

    <div v-else-if="tokenStatus === 'invalid'" style="text-align:center;">
      <p style="color:#dc2626;margin-bottom:0.75rem;font-weight:500;">Invite link invalid or expired</p>
      <p style="color:#6b7280;font-size:0.875rem;">Please ask your contact to send a new invite.</p>
    </div>

    <template v-else>
      <p style="font-size:0.875rem;color:#6b7280;margin-bottom:1.25rem;text-align:center;">
        Invited by <strong>{{ inviterName }}</strong>
      </p>

      <form @submit.prevent="handleRegister">
        <div>
          <label for="reg-email" style="display:block;margin-bottom:0.375rem;font-size:0.875rem;">Email</label>
          <input id="reg-email" type="email" :value="inviteEmail" readonly class="input" style="background:#f9fafb;cursor:not-allowed;" />
        </div>
        <div>
          <label for="reg-name" style="display:block;margin-bottom:0.375rem;font-size:0.875rem;">Full name</label>
          <input id="reg-name" v-model="name" type="text" required minlength="2" maxlength="100" class="input" autocomplete="name" />
          <span v-if="fieldErrors.name" class="field-error">{{ fieldErrors.name[0] }}</span>
        </div>
        <div>
          <label for="reg-password" style="display:block;margin-bottom:0.375rem;font-size:0.875rem;">Password</label>
          <input id="reg-password" v-model="password" type="password" required minlength="8" class="input" autocomplete="new-password" />
          <span v-if="fieldErrors.password" class="field-error">{{ fieldErrors.password[0] }}</span>
        </div>
        <div>
          <label for="reg-confirm" style="display:block;margin-bottom:0.375rem;font-size:0.875rem;">Confirm password</label>
          <input id="reg-confirm" v-model="passwordConfirm" type="password" required minlength="8" class="input" autocomplete="new-password" />
        </div>

        <div v-if="error" style="color:#dc2626;font-size:0.875rem;margin-bottom:0.75rem;">{{ error }}</div>

        <button type="submit" class="btn" style="width:100%;" :disabled="authStore.isLoading">
          {{ authStore.isLoading ? 'Creating account…' : 'Create account' }}
        </button>
      </form>
    </template>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import api from '../utils/api'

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
    else               error.value = data?.message || 'An error occurred.'
  }
}
</script>

<style scoped>
.field-error { display: block; color: #dc2626; font-size: 0.75rem; margin-top: -0.625rem; margin-bottom: 0.5rem; }
</style>
