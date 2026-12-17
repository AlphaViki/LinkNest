import { ref, computed } from 'vue'
import { defineStore } from 'pinia'
import api from '../utils/api'

const ME_CACHE_TTL = 60_000

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null)
  const token = ref(localStorage.getItem('auth_token') || null)
  const otpSessionId = ref(null)
  const isLoading = ref(false)
  const unreachable = ref(false) // the session could not be checked at startup

  let lastMeFetch = 0

  const isAuthenticated = computed(() => !!token.value)

  async function login(email, password) {
    isLoading.value = true
    try {
      const response = await api.post('/api/auth/login', { email, password })

      if (response.status === 202 && response.data.data?.requires_otp) {
        otpSessionId.value = response.data.data.otp_session_id
        return { requiresOtp: true }
      }

      if (response.data.success && response.data.data?.token) {
        setAuth(response.data.data.user, response.data.data.token)
        return { success: true }
      }

      return response.data
    } finally {
      isLoading.value = false
    }
  }

  async function verifyOtp(code) {
    if (!otpSessionId.value) throw new Error('No active OTP session')
    isLoading.value = true
    try {
      const response = await api.post('/api/auth/otp/verify', {
        otp_session_id: otpSessionId.value,
        code,
      })
      if (response.data.success) {
        setAuth(response.data.data.user, response.data.data.token)
        otpSessionId.value = null
        return { success: true }
      }
      return response.data
    } finally {
      isLoading.value = false
    }
  }

  async function resendOtp() {
    if (!otpSessionId.value) throw new Error('No active OTP session')
    const response = await api.post('/api/auth/otp/resend', {
      otp_session_id: otpSessionId.value,
    })
    if (response.data.success) {
      otpSessionId.value = response.data.data.otp_session_id
    }
    return response.data
  }

  async function fetchMe() {
    if (!token.value) return null
    if (user.value && Date.now() - lastMeFetch < ME_CACHE_TTL) return user.value
    try {
      const response = await api.get('/api/auth/me')
      if (response.data.success) {
        user.value = response.data.data
        lastMeFetch = Date.now()
        unreachable.value = false
        return user.value
      }
      clearAuth()
    } catch (err) {
      // Only the server saying so ends the session; a lost connection or a busy
      // server must not sign anyone out.
      if (err.response?.status === 401) clearAuth()
      else if (user.value) return user.value
      else unreachable.value = true
    }
    return null
  }

  async function register(token, name, password, passwordConfirmation) {
    isLoading.value = true
    try {
      const response = await api.post('/api/auth/register', {
        token,
        name,
        password,
        password_confirmation: passwordConfirmation,
      })
      if (response.data.success) {
        setAuth(response.data.data.user, response.data.data.token)
        return { success: true }
      }
      return response.data
    } finally {
      isLoading.value = false
    }
  }

  async function logout() {
    try {
      if (token.value) await api.post('/api/auth/logout')
    } finally {
      clearAuth()
    }
  }

  function setAuth(userData, authToken) {
    user.value = userData
    token.value = authToken
    lastMeFetch = Date.now()
    localStorage.setItem('auth_token', authToken)
  }

  function clearAuth() {
    user.value = null
    token.value = null
    otpSessionId.value = null
    lastMeFetch = 0
    localStorage.removeItem('auth_token')
  }

  return {
    user,
    token,
    otpSessionId,
    isLoading,
    unreachable,
    isAuthenticated,
    login,
    register,
    verifyOtp,
    resendOtp,
    fetchMe,
    logout,
    clearAuth,
  }
})
