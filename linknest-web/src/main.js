import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import api from './utils/api'

import App from './App.vue'
import router from './router'

globalThis.Pusher = Pusher

globalThis.Echo = new Echo({
  broadcaster: 'pusher',
  key: import.meta.env.VITE_PUSHER_APP_KEY,
  cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER,
  forceTLS: true,
  // Custom authorizer uses api.js (which carries the Bearer token) so private
  // channel auth always uses the current session token, not a stale one.
  authorizer: (channel) => ({
    authorize: (socketId, callback) => {
      api.post('/api/broadcasting/auth', {
        socket_id: socketId,
        channel_name: channel.name,
      })
        .then(r => callback(null, r.data))
        .catch(e => callback(e))
    },
  }),
})

const app = createApp(App)

app.use(createPinia())
app.use(router)

app.mount('#app')
