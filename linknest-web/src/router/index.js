import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

import LoginView from '../views/LoginView.vue'
import OtpVerifyView from '../views/OtpVerifyView.vue'
import RegisterView from '../views/RegisterView.vue'
import PendingView from '../views/PendingView.vue'
import ChatView from '../views/ChatView.vue'
import ProfileView from '../views/ProfileView.vue'
import AdminView from '../views/AdminView.vue'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', redirect: '/login' },

    { path: '/login', name: 'login', component: LoginView },
    { path: '/login/verify', name: 'login-verify', component: OtpVerifyView },
    { path: '/register', name: 'register', component: RegisterView },

    { path: '/pending', name: 'pending', component: PendingView },

    { path: '/chat', name: 'chat', component: ChatView },
    { path: '/chat/:conversationId', name: 'chat-conversation', component: ChatView },
    { path: '/profile', name: 'profile', component: ProfileView },

    { path: '/admin', name: 'admin', component: AdminView },
    { path: '/admin/approval', name: 'admin-approval', component: AdminView },
    { path: '/admin/users', name: 'admin-users', component: AdminView },
    { path: '/admin/invites', name: 'admin-invites', component: AdminView },

    // Unknown paths (including retired routes and stale bookmarks) fall back to
    // '/', which the navigation guard then resolves to the right landing page
    // for the current user — admins to /admin, chat users to /chat, signed-out
    // visitors to /login — instead of rendering a blank screen.
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})

const PUBLIC_ROUTES = new Set(['login', 'register'])

function redirectForUser(user, to, next) {
  if (user.status === 1) {
    return to.name === 'pending' ? next() : next({ name: 'pending' })
  }
  if (PUBLIC_ROUTES.has(to.name) || to.name === 'pending') {
    // Default landing after login: admins → dashboard, users → chat.
    return next({ name: user.role === 'admin' ? 'admin' : 'chat' })
  }
  // Admins may roam freely (chat + dashboard); regular users stay out of /admin.
  if (user.role === 'chat_user' && to.path.startsWith('/admin')) {
    return next({ name: 'chat' })
  }
  return next()
}

router.beforeEach(async (to, from, next) => {
  const authStore = useAuthStore()
  authStore.isNavigating = true

  // OTP verify: only reachable if an otpSessionId is held in the store
  if (to.name === 'login-verify') {
    return authStore.otpSessionId ? next() : next({ name: 'login' })
  }

  // No token — public routes only
  if (!authStore.token) {
    return PUBLIC_ROUTES.has(to.name) ? next() : next({ name: 'login' })
  }

  // Token present — resolve user (cached for 60 s)
  try {
    const user = await authStore.fetchMe()
    if (!user) {
      authStore.clearAuth()
      return next({ name: 'login' })
    }
    return redirectForUser(user, to, next)
  } catch {
    authStore.clearAuth()
    return next({ name: 'login' })
  }
})

router.afterEach(() => {
  useAuthStore().isNavigating = false
})

export default router
