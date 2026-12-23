/// <reference types="vitest/config" />
import { fileURLToPath, URL } from 'node:url'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import { defineConfig } from 'vite'

const api = process.env.VITE_API_PROXY ?? 'http://127.0.0.1:8000'
// Extra host names Vite may answer to (comma separated), e.g. a domain behind Nginx.
const allowedHosts = (process.env.VITE_ALLOWED_HOSTS ?? '')
  .split(',')
  .map((h) => h.trim())
  .filter(Boolean)

const proxy = {
  '/api': { target: api, changeOrigin: false, xfwd: true },
  '/sanctum': { target: api, changeOrigin: false, xfwd: true },
}

// The SPA and the API are served from the same origin in development: Vite proxies
// /api and /sanctum to Laravel, so Sanctum session cookies work without CORS.
export default defineConfig({
  plugins: [vue(), tailwindcss()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    port: 5173,
    strictPort: true,
    allowedHosts,
    proxy,
  },
  // `vite preview` serves the production build (Docker) with the same port, hosts and API proxy.
  preview: {
    port: 5173,
    strictPort: true,
    allowedHosts,
    proxy,
  },
  test: {
    environment: 'jsdom',
  },
})
