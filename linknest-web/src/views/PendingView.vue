<template>
  <div class="card" style="text-align:center;">
    <div style="font-size:3rem;margin-bottom:1rem;">⏳</div>
    <h2 style="margin-bottom:0.75rem;">Awaiting approval</h2>
    <p style="color:#6b7280;font-size:0.9375rem;line-height:1.6;margin-bottom:1.5rem;">
      Your account has been submitted for approval.<br />
      You'll receive an email once you're approved.
    </p>
    <button class="btn" style="width:100%;" @click="handleLogout" :disabled="loggingOut">
      {{ loggingOut ? 'Logging out…' : 'Log out' }}
    </button>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const router     = useRouter()
const authStore  = useAuthStore()
const loggingOut = ref(false)

async function handleLogout() {
  loggingOut.value = true
  await authStore.logout()
  router.push({ name: 'login' })
}
</script>
