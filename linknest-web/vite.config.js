import { fileURLToPath, URL } from 'node:url'

import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'

import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig(({ mode }) => {
  // Single source of truth for the app name: APP_NAME in the Laravel root .env
  // (one directory up). Injected at build time so the whole SPA reflects it.
  const rootEnv = loadEnv(mode, fileURLToPath(new URL('..', import.meta.url)), '')
  const appName = rootEnv.APP_NAME || 'App'

  return {
    define: {
      'import.meta.env.VITE_APP_NAME': JSON.stringify(appName),
    },
    plugins: [
      vue(),
      vueDevTools(),
      // Replace %VITE_APP_NAME% tokens in index.html with the resolved name.
      {
        name: 'html-app-name',
        transformIndexHtml: (html) => html.replaceAll('%VITE_APP_NAME%', appName),
      },
      VitePWA({
        registerType: 'autoUpdate',
        devOptions: { enabled: true, type: 'module' },
        strategies: 'injectManifest',
        srcDir: 'src',
        filename: 'sw.js',
        manifest: {
          name: appName,
          short_name: appName,
          description: 'Private chat for friends',
          start_url: '/',
          display: 'standalone',
          background_color: '#0C447C',
          theme_color: '#0C447C',
          icons: [
            { src: '/icons/icon-192.png',         sizes: '192x192', type: 'image/png' },
            { src: '/icons/icon-512.png',          sizes: '512x512', type: 'image/png' },
            { src: '/icons/icon-512-maskable.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
            { src: '/icons/apple-touch-icon.png',  sizes: '180x180', type: 'image/png' },
          ],
        },
      }),
    ],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url))
      },
    },
  }
})
