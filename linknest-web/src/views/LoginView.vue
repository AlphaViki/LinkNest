<template>
  <AuthLayout title="Log in" :subtitle="`Welcome back to ${APP_NAME}.`">
    <form @submit.prevent="handleLogin">
      <div v-if="flashMessage" class="notice notice-info" role="status">{{ flashMessage }}</div>
      <div class="field">
        <label for="email" class="field-label">Email</label>
        <input id="email" v-model="email" type="email" required class="input" autocomplete="username" inputmode="email" autocapitalize="none" />
      </div>
      <div class="field">
        <label for="password" class="field-label">Password</label>
        <PasswordInput id="password" v-model="password" required autocomplete="current-password" />
      </div>
      <div v-if="error" class="notice notice-error" role="alert">{{ error }}</div>
      <button type="submit" class="btn btn-block" :disabled="authStore.isLoading">
        {{ authStore.isLoading ? 'Logging in…' : 'Log in' }}
      </button>
    </form>
  </AuthLayout>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { APP_NAME } from '../utils/appName'
import AuthLayout from '../components/ui/AuthLayout.vue'
import PasswordInput from '../components/ui/PasswordInput.vue'

const email = ref('')
const password = ref('')
const error = ref('')
const flashMessage = ref('')
const router = useRouter()
const authStore = useAuthStore()

// Kept until this page is left: an expired session reloads it once, and the
// message has to survive that.
onMounted(() => { flashMessage.value = sessionStorage.getItem('auth_flash') ?? '' })
onBeforeUnmount(() => sessionStorage.removeItem('auth_flash'))

function resolveRedirect() {
  const saved = sessionStorage.getItem('postLoginRedirect')
  if (saved) {
    sessionStorage.removeItem('postLoginRedirect')
    return { path: saved }
  }
  return { name: authStore.user?.role === 'admin' ? 'admin' : 'chat' }
}

async function handleLogin() {
  error.value = ''
  try {
    const result = await authStore.login(email.value, password.value)
    if (result.requiresOtp) {
      router.push({ name: 'login-verify' })
    } else if (result.success) {
      router.push(resolveRedirect())
    } else {
      error.value = result.message || 'Login failed.'
    }
  } catch (e) {
    error.value = e.response?.data?.message || 'Could not log in. Check your connection and try again.'
  }
}
</script>
