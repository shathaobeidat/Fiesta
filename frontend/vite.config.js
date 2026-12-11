import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

/*
 * The React app and the Laravel API look like ONE website to the browser:
 * Vite forwards /api, /sanctum and /storage (uploaded photos) to Laravel (php artisan serve on :8000).
 * Same origin = Sanctum session cookies + CSRF work without any CORS setup.
 * Port 5175 (5173 is used by the portfolio project on this machine).
 */
const backend = 'http://127.0.0.1:8000'

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5175,
    strictPort: true,
    proxy: {
      '/api': { target: backend, changeOrigin: false },
      '/sanctum': { target: backend, changeOrigin: false },
      '/storage': { target: backend, changeOrigin: false }, // uploaded service photos
    },
  },
})
