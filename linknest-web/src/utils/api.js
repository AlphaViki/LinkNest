import axios from 'axios';

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8000',
  withCredentials: true,
  headers: {
    'Accept': 'application/json',
    'Content-Type': 'application/json'
  }
});

api.interceptors.request.use(config => {
  const token = localStorage.getItem('auth_token');
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

api.interceptors.response.use(
  response => response,
  error => {
    // Laravel's rate limiter answers a bare "Too Many Attempts." Say how long to
    // wait instead. App-specific 429s (e.g. OTP_COOLDOWN) carry a code and keep theirs.
    if (error.response?.status === 429 && error.response.data && !error.response.data.code) {
      const secs = Number.parseInt(error.response.headers?.['retry-after'], 10)
      const wait = secs > 90 ? `${Math.ceil(secs / 60)} minutes` : secs > 0 ? `${secs} seconds` : 'a moment'
      error.response.data.message = `Too many attempts. Please wait ${wait} and try again.`
    }
    if (error.response?.status === 401) {
      localStorage.removeItem('auth_token')
      const path = globalThis.location.pathname
      if (path !== '/login') {
        // Save current route to return to after re-login
        if (path !== '/' && !path.startsWith('/login')) {
          sessionStorage.setItem('postLoginRedirect', path)
        }
        sessionStorage.setItem('auth_flash', 'Your session expired. Please log in again.')
        globalThis.location.href = '/login'
      }
    }
    return Promise.reject(error)
  }
)

export default api;
