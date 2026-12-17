import { ref } from 'vue'
import { defineStore } from 'pinia'
import api from '../utils/api'

export const useAdminStore = defineStore('admin', () => {
  const pendingUsers = ref([])
  const allUsers     = ref([])
  const allInvites   = ref([])

  async function loadPending() {
    const res = await api.get('/api/admin/pending')
    if (res.data.success) pendingUsers.value = res.data.data
  }

  async function approve(id) {
    const res = await api.post(`/api/admin/users/${id}/approve`)
    if (res.data.success) {
      pendingUsers.value = pendingUsers.value.filter(u => u.id !== id)
      const idx = allUsers.value.findIndex(u => u.id === id)
      if (idx !== -1) allUsers.value[idx].status = 2
    }
    return res.data
  }

  async function reject(id) {
    const res = await api.post(`/api/admin/users/${id}/reject`)
    if (res.data.success) {
      pendingUsers.value = pendingUsers.value.filter(u => u.id !== id)
      const idx = allUsers.value.findIndex(u => u.id === id)
      if (idx !== -1) allUsers.value[idx].status = 4
    }
    return res.data
  }

  async function loadUsers() {
    const res = await api.get('/api/admin/users')
    if (res.data.success) allUsers.value = res.data.data
  }

  async function deactivate(id) {
    const res = await api.post(`/api/admin/users/${id}/deactivate`)
    if (res.data.success) {
      const idx = allUsers.value.findIndex(u => u.id === id)
      if (idx !== -1) allUsers.value[idx].status = 3
    }
    return res.data
  }

  async function activate(id) {
    const res = await api.post(`/api/admin/users/${id}/activate`)
    if (res.data.success) {
      const idx = allUsers.value.findIndex(u => u.id === id)
      if (idx !== -1) allUsers.value[idx].status = 2
    }
    return res.data
  }

  async function loadInvites() {
    const res = await api.get('/api/admin/invites')
    if (res.data.success) allInvites.value = res.data.data
  }

  let subscribed = false
  function subscribeToNotifications() {
    if (!globalThis.Echo || subscribed) return
    subscribed = true
    globalThis.Echo.private('admin.notifications')
      .listen('.PendingUserRegistered', (e) => {
        if (!pendingUsers.value.find(u => u.id === e.user.id)) {
          pendingUsers.value.unshift(e.user)
        }
      })
  }

  function reset() {
    pendingUsers.value = []
    allUsers.value     = []
    allInvites.value   = []
    subscribed = false
  }

  return {
    pendingUsers,
    allUsers,
    allInvites,
    loadPending,
    approve,
    reject,
    loadUsers,
    deactivate,
    activate,
    loadInvites,
    subscribeToNotifications,
    reset,
  }
})
