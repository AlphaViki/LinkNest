import { ref } from 'vue'
import { defineStore } from 'pinia'
import api from '../utils/api'

export const useUsersStore = defineStore('users', () => {
  const availableUsers = ref([])
  const onlineUserIds  = ref([])

  async function loadAvailable() {
    const res = await api.get('/api/users/available')
    if (res.data.success) availableUsers.value = res.data.data
  }

  function initPresence() {
    if (!globalThis.Echo) return

    globalThis.Echo.join('presence-online')
      .here(users => {
        onlineUserIds.value = users.map(u => u.id)
      })
      .joining(user => {
        if (!onlineUserIds.value.includes(user.id)) {
          onlineUserIds.value.push(user.id)
        }
      })
      .leaving(user => {
        onlineUserIds.value = onlineUserIds.value.filter(id => id !== user.id)
      })
  }

  function isOnline(userId) {
    return onlineUserIds.value.includes(userId)
  }

  function reset() {
    availableUsers.value = []
    onlineUserIds.value  = []
  }

  return { availableUsers, onlineUserIds, loadAvailable, initPresence, isOnline, reset }
})
