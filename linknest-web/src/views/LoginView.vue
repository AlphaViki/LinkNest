<template>
  <div class="card">
    <h2 style="margin-bottom: 1.5rem; text-align: center;">Welcome to {{ APP_NAME }}</h2>

    <div v-if="flashMessage" class="alert alert-info" style="margin-bottom: 1rem;">
      {{ flashMessage }}
    </div>

    <form @submit.prevent="handleLogin">
      <div>
        <label for="email" style="display: block; margin-bottom: 0.5rem;">Email</label>
        <input id="email" type="email" v-model="email" required class="input" autocomplete="email" />
      </div>
      <div>
        <label for="password" style="display: block; margin-bottom: 0.5rem;">Password</label>
        <div class="password-wrap">
          <input
            id="password"
            :type="showPassword ? 'text' : 'password'"
            v-model="password"
            required
            class="input"
            autocomplete="current-password"
          />
          <button
            type="button"
            class="password-toggle"
            :aria-label="showPassword ? 'Hide password' : 'Show password'"
            :aria-pressed="showPassword"
            @click="showPassword = !showPassword"
          >
            <svg v-if="!showPassword" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" />
              <circle cx="12" cy="12" r="3" />
            </svg>
            <svg v-else xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M9.88 9.88a3 3 0 0 0 4.24 4.24" />
              <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
              <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
              <line x1="2" x2="22" y1="2" y2="22" />
            </svg>
          </button>
        </div>
      </div>
      <div v-if="error" style="color: #dc2626; margin-bottom: 1rem; text-align: center; font-size: 0.875rem;">
        {{ error }}
      </div>
      <button type="submit" class="btn" style="width: 100%;" :disabled="authStore.isLoading">
        {{ authStore.isLoading ? 'Logging in…' : 'Log in' }}
      </button>
    </form>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { APP_NAME } from '../utils/appName'

const email = ref('')
const password = ref('')
const showPassword = ref(false)
const error = ref('')
const flashMessage = ref('')
const router = useRouter()
const authStore = useAuthStore()

onMounted(() => {
  const flash = sessionStorage.getItem('auth_flash')
  if (flash) {
    sessionStorage.removeItem('auth_flash')
    flashMessage.value = flash
  }
})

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
    error.value = e.response?.data?.message || 'An error occurred.'
  }
}
</script>

<style scoped>
.password-wrap {
  position: relative;
}
.password-wrap .input {
  /* leave room for the toggle button so text never sits under the icon */
  padding-right: 2.75rem;
}
.password-toggle {
  position: absolute;
  top: 50%;
  right: 0.5rem;
  transform: translateY(-50%);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 0.25rem;
  background: none;
  border: none;
  cursor: pointer;
  color: #6b7280;
  border-radius: 0.25rem;
}
.password-toggle:hover {
  color: #111827;
}
.password-toggle:focus-visible {
  outline: 2px solid #0C447C;
  outline-offset: 1px;
}

.alert-info {
  background-color: #eff6ff;
  border: 1px solid #bfdbfe;
  color: #1d4ed8;
  padding: 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.875rem;
}
</style>
