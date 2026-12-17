<template>
  <AuthLayout title="Waiting for approval" subtitle="Your account has been sent for approval. We'll email you once you're in.">
    <div class="stack">
      <button type="button" class="btn btn-secondary btn-block" :disabled="loggingOut" @click="handleLogout">
        {{ loggingOut ? 'Logging out…' : 'Log out' }}
      </button>
    </div>
  </AuthLayout>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import AuthLayout from '../components/ui/AuthLayout.vue'

const router     = useRouter()
const authStore  = useAuthStore()
const loggingOut = ref(false)

async function handleLogout() {
  loggingOut.value = true
  await authStore.logout().catch(() => {}) // signed out locally either way
  router.push({ name: 'login' })
}
</script>
