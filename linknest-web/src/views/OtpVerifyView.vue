<template>
  <AuthLayout title="Enter your code" subtitle="We sent a 6-digit code to your email address.">
    <form @submit.prevent="handleVerify">
      <fieldset>
        <legend class="sr-only">One-time code</legend>
        <div class="otp-boxes">
          <input
            v-for="(_, i) in digits"
            :key="i"
            :ref="el => { if (el) inputRefs[i] = el }"
            type="text"
            inputmode="numeric"
            :autocomplete="i === 0 ? 'one-time-code' : 'off'"
            :value="digits[i]"
            class="input otp-box"
            :aria-label="`Digit ${i + 1}`"
            @focus="$event.target.select()"
            @input="onInput(i, $event)"
            @keydown="onKeyDown(i, $event)"
            @paste.prevent="onPaste($event)"
          />
        </div>
      </fieldset>

      <div v-if="error" class="notice notice-error" role="alert">
        {{ error }}
        <template v-if="attemptsRemaining < 3">{{ attemptsRemaining }} attempt{{ attemptsRemaining === 1 ? '' : 's' }} left.</template>
      </div>

      <button type="submit" class="btn btn-block" :disabled="code.length !== 6 || authStore.isLoading">
        {{ authStore.isLoading ? 'Verifying…' : 'Verify' }}
      </button>
    </form>

    <div class="links">
      <span v-if="countdown > 0" class="wait">Resend code in {{ countdown }}s</span>
      <button v-else type="button" class="btn btn-ghost" :disabled="resending" @click="handleResend">
        {{ resending ? 'Sending…' : 'Resend code' }}
      </button>
      <RouterLink to="/login" class="btn btn-ghost">Back to log in</RouterLink>
    </div>
  </AuthLayout>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import AuthLayout from '../components/ui/AuthLayout.vue'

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
  // Phones autofill the whole code into the first box
  if (raw.length > 2) { fillFrom(raw); return }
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
  fillFrom(event.clipboardData.getData('text').replaceAll(/\D/g, ''))
}

function fillFrom(text) {
  digits.value = Array.from({ length: 6 }, (_, i) => text[i] ?? '')
  inputRefs.value.forEach((el, i) => { el.value = digits.value[i] })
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
      handleFailure(result)
    }
  } catch (e) {
    handleFailure(e.response?.data)
  }
}

// The API answers a wrong code with an error status, so this is reached from
// the catch above as well.
function handleFailure(data) {
  if (data?.code === 'OTP_MAX_ATTEMPTS') {
    sessionStorage.setItem('auth_flash', 'Too many incorrect codes. Please log in again.')
    router.push({ name: 'login' })
    return
  }
  error.value = data?.message || 'Could not verify the code. Check your connection and try again.'
  if (data?.code !== 'OTP_INVALID') return
  attemptsRemaining.value = Math.max(0, attemptsRemaining.value - 1)
  digits.value = ['', '', '', '', '', '']
  inputRefs.value[0]?.focus()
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
    error.value = e.response?.data?.message || 'Could not send a new code. Please try again.'
  } finally {
    resending.value = false
  }
}
</script>

<style scoped>
fieldset { border: 0; min-width: 0; }
.otp-boxes { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: var(--sp-2); }
.otp-box { height: 3.25rem; padding: 0; text-align: center; font-size: 1.5rem; font-weight: 600; }
.links { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; margin-top: var(--sp-3); }
.wait { font-size: var(--text-sm); color: var(--text-muted); }
</style>
