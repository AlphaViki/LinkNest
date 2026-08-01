<template>
  <div class="card">
    <h2 style="margin-bottom: 0.75rem; text-align: center;">Verify your identity</h2>
    <p style="text-align: center; margin-bottom: 1.5rem; color: #6b7280; font-size: 0.875rem;">
      A 6-digit code was sent to your email address.
    </p>

    <form @submit.prevent="handleVerify">
      <fieldset style="border: none; padding: 0; margin: 0 0 1rem 0;">
        <legend class="sr-only">One-time code</legend>
        <div class="otp-boxes">
          <input
            v-for="(_, i) in digits"
            :key="i"
            :ref="el => { if (el) inputRefs[i] = el }"
            type="text"
            inputmode="numeric"
            maxlength="1"
            :value="digits[i]"
            class="otp-box"
            :aria-label="`Digit ${i + 1}`"
            @input="onInput(i, $event)"
            @keydown="onKeyDown(i, $event)"
            @paste.prevent="onPaste($event)"
          />
        </div>
      </fieldset>

      <div v-if="attemptsRemaining < 3" style="color: #b45309; font-size: 0.875rem; margin-bottom: 0.75rem; text-align: center;">
        {{ attemptsRemaining }} attempt{{ attemptsRemaining === 1 ? '' : 's' }} remaining
      </div>

      <div v-if="error" style="color: #dc2626; margin-bottom: 0.75rem; text-align: center; font-size: 0.875rem;">
        {{ error }}
      </div>

      <button
        type="submit"
        class="btn"
        style="width: 100%; margin-bottom: 1rem;"
        :disabled="code.length !== 6 || authStore.isLoading"
      >
        {{ authStore.isLoading ? 'Verifying…' : 'Verify' }}
      </button>
    </form>

    <div style="text-align: center; font-size: 0.875rem;">
      <span v-if="countdown > 0" style="color: #9ca3af;">
        Resend code in {{ countdown }}s
      </span>
      <button
        v-else
        type="button"
        class="resend-btn"
        :disabled="resending"
        @click="handleResend"
      >
        {{ resending ? 'Sending…' : 'Resend code' }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const router = useRouter()
const authStore = useAuthStore()

const digits = ref(['', '', '', '', '', ''])
const inputRefs = ref([])
const error = ref('')
const resending = ref(false)
const attemptsRemaining = ref(3)
const countdown = ref(60)

let countdownTimer = null

const code = computed(() => digits.value.join(''))

onMounted(() => {
  inputRefs.value[0]?.focus()
  startCountdown()
})

onUnmounted(() => clearInterval(countdownTimer))

function startCountdown() {
  countdown.value = 60
  clearInterval(countdownTimer)
  countdownTimer = setInterval(() => {
    if (countdown.value > 0) {
      countdown.value--
    } else {
      clearInterval(countdownTimer)
    }
  }, 1000)
}

function onInput(index, event) {
  const raw = event.target.value.replaceAll(/\D/g, '')
  digits.value[index] = raw.slice(-1)
  event.target.value = digits.value[index]
  if (digits.value[index] && index < 5) {
    inputRefs.value[index + 1]?.focus()
  }
}

function onKeyDown(index, event) {
  if (event.key === 'Backspace' && !digits.value[index] && index > 0) {
    digits.value[index - 1] = ''
    inputRefs.value[index - 1]?.focus()
  }
}

function onPaste(event) {
  const pasted = event.clipboardData.getData('text').replaceAll(/\D/g, '').slice(0, 6)
  pasted.split('').forEach((char, i) => { digits.value[i] = char })
  const nextEmpty = digits.value.findIndex(d => !d)
  const focusIndex = nextEmpty === -1 ? 5 : nextEmpty
  inputRefs.value[focusIndex]?.focus()
}

async function handleVerify() {
  error.value = ''
  try {
    const result = await authStore.verifyOtp(code.value)
    if (result.success) {
      const saved = sessionStorage.getItem('postLoginRedirect')
      if (saved) {
        sessionStorage.removeItem('postLoginRedirect')
        router.push({ path: saved })
      } else {
        router.push({ name: authStore.user?.role === 'admin' ? 'admin' : 'chat' })
      }
    } else {
      attemptsRemaining.value = Math.max(0, attemptsRemaining.value - 1)
      digits.value = ['', '', '', '', '', '']
      inputRefs.value[0]?.focus()
      error.value = result.message || 'Invalid code.'
      if (result.code === 'OTP_MAX_ATTEMPTS') {
        router.push({ name: 'login' })
      }
    }
  } catch (e) {
    error.value = e.response?.data?.message || 'An error occurred.'
  }
}

async function handleResend() {
  error.value = ''
  resending.value = true
  try {
    const result = await authStore.resendOtp()
    if (result.success) {
      digits.value = ['', '', '', '', '', '']
      attemptsRemaining.value = 3
      inputRefs.value[0]?.focus()
      startCountdown()
    } else {
      error.value = result.message || 'Failed to resend code.'
    }
  } catch (e) {
    error.value = e.response?.data?.message || 'An error occurred.'
  } finally {
    resending.value = false
  }
}
</script>

<style scoped>
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

.otp-boxes {
  display: flex;
  gap: 0.5rem;
  justify-content: center;
  margin-bottom: 1rem;
}

.otp-box {
  width: 2.75rem;
  height: 3.25rem;
  text-align: center;
  font-size: 1.5rem;
  font-weight: 600;
  border: 1.5px solid #d1d5db;
  border-radius: 0.375rem;
  background: white;
  transition: border-color 0.15s;
}

.otp-box:focus {
  outline: none;
  border-color: #0C447C;
  box-shadow: 0 0 0 2px rgba(12, 68, 124, 0.2);
}

.resend-btn {
  background: none;
  border: none;
  color: #0C447C;
  cursor: pointer;
  font-size: 0.875rem;
  text-decoration: underline;
  padding: 0;
}

.resend-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}
</style>
