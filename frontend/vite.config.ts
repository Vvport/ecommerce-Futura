import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vite'

export default defineConfig({
  plugins: [vue(), tailwindcss()],
  server: {
    port: 5173,
    // em desenvolvimento a API Laravel roda em `php artisan serve` (porta 8000)
    proxy: { '/api': 'http://127.0.0.1:8000' },
  },
})
