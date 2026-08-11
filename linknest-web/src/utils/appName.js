// App display name — injected at build time from the Laravel root .env APP_NAME
// (see vite.config.js). Single import point with a safe fallback.
export const APP_NAME = import.meta.env.VITE_APP_NAME || 'App'
